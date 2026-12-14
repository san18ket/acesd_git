<?php
declare(strict_types=1);

/**
 * Orders & Sandbox Payment Engine (Phase 10 + Final Security Hardening)
 * Enforces fail-closed checkout availability, authorization-first idempotency with
 * request fingerprinting, transactional concurrency locking, and strict state transitions.
 */

function getCheckoutAvailability(): array
{
    $currency = defined('PAYMENT_CURRENCY') ? (string)PAYMENT_CURRENCY : '';
    $validCurrency = preg_match('/^[A-Z]{3}$/', $currency) === 1;
    $sandboxOn = defined('APP_ENV')
        && APP_ENV !== 'production'
        && defined('PAYMENT_MODE') && PAYMENT_MODE === 'test'
        && defined('PAYMENT_TEST_ENABLED') && PAYMENT_TEST_ENABLED === true
        && $validCurrency;

    if ($sandboxOn) {
        return [
            'available' => true,
            'mode'      => 'sandbox',
            'currency'  => $currency,
            'reason'    => '',
        ];
    }

    $reason = (defined('APP_ENV') && APP_ENV === 'production')
        ? 'Online checkout is disabled in production until an approved live payment provider is configured.'
        : 'Online checkout is currently unavailable. Verify PAYMENT_MODE=test, PAYMENT_TEST_ENABLED=true, and valid PAYMENT_CURRENCY.';

    return [
        'available' => false,
        'mode'      => 'disabled',
        'currency'  => $validCurrency ? $currency : 'INR',
        'reason'    => $reason,
    ];
}

function isCheckoutAvailable(): bool
{
    return (bool)getCheckoutAvailability()['available'];
}

function isSandboxPaymentsEnabled(): bool
{
    $policy = getCheckoutAvailability();
    return !empty($policy['available']) && ($policy['mode'] ?? '') === 'sandbox';
}

function generateOrderRef(bool $isSandbox = true): string
{
    $prefix = ($isSandbox ? 'SBX-' : 'ORD-') . date('Ymd') . '-';
    return $prefix . strtoupper(bin2hex(random_bytes(3)));
}

function generateTransactionRef(bool $isSandbox = true): string
{
    $prefix = ($isSandbox ? 'TXN-SBX-' : 'TXN-') . date('Ymd') . '-';
    return $prefix . strtoupper(bin2hex(random_bytes(4)));
}

/**
 * Execute a transactional DB closure with bounded deadlock retry (SQLSTATE 40001 / 1213 / 1205).
 */
function runWithDeadlockRetry(PDO $pdo, callable $callback, int $maxAttempts = 3): mixed
{
    $attempt = 0;
    while (true) {
        $attempt++;
        try {
            return $callback($pdo);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $msg = $e->getMessage();
            $isTransient = in_array((string)$e->getCode(), ['40001', 'HY000'], true)
                && (str_contains($msg, '1213') || str_contains($msg, '1205') || stripos($msg, 'deadlock') !== false);
            if ($isTransient && $attempt < $maxAttempts) {
                usleep(25000 * $attempt);
                continue;
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

/**
 * Create a sandbox order strictly from DB course prices inside a concurrency-safe transaction.
 * Fails closed whenever sandbox checkout is disabled or non-sandbox live checkout is attempted.
 */
function createCourseOrder(int $accountId, array $courseIds, bool $isSandbox = true, string $notes = ''): array
{
    if (!$isSandbox) {
        return [
            'success' => false,
            'code'    => 403,
            'message' => 'Live online checkout is unavailable because no real payment provider is configured.',
        ];
    }

    $availability = getCheckoutAvailability();
    if (empty($availability['available']) || ($availability['mode'] ?? '') !== 'sandbox') {
        return [
            'success' => false,
            'code'    => 403,
            'message' => (string)($availability['reason'] ?? 'Checkout is currently unavailable.'),
        ];
    }

    if ($accountId <= 0) {
        return ['success' => false, 'code' => 401, 'message' => 'Active verified student account required.'];
    }

    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $courseIds), static fn($id) => $id > 0)));
    sort($cleanIds, SORT_NUMERIC);
    if (empty($cleanIds)) {
        return ['success' => false, 'code' => 422, 'message' => 'Select at least one published course.'];
    }

    $currency = (string)$availability['currency'];
    $pdo      = getPdo();

    try {
        return runWithDeadlockRetry($pdo, static function (PDO $pdo) use ($accountId, $cleanIds, $currency, $notes): array {
            $pdo->beginTransaction();

            // 1. Lock student account row to serialize concurrent order creation for this student
            $accStmt = $pdo->prepare('SELECT * FROM `student_accounts` WHERE `id` = :aid LIMIT 1 FOR UPDATE');
            $accStmt->execute([':aid' => $accountId]);
            $account = $accStmt->fetch();
            if (!$account || (string)$account['status'] !== 'active') {
                $pdo->rollBack();
                return ['success' => false, 'code' => 403, 'message' => 'Active verified student account required to place an order.'];
            }

            // 2. Lock existing course enrollments inside transaction to prevent purchase-vs-enrollment races
            $enrolledMap = [];
            $studentDbId = !empty($account['student_id']) ? (int)$account['student_id'] : 0;
            if ($studentDbId > 0) {
                $scStmt = $pdo->prepare('SELECT `course_id`, `status` FROM `student_courses` WHERE `student_id` = :sid FOR UPDATE');
                $scStmt->execute([':sid' => $studentDbId]);
                foreach ($scStmt->fetchAll() as $scRow) {
                    $enrolledMap[(int)$scRow['course_id']] = (string)$scRow['status'];
                }
            }

            // 3. Validate courses & compute authoritative minor-unit pricing inside lock
            $items         = [];
            $subtotalMinor = 0;
            $discountMinor = 0;
            $totalMinor    = 0;

            foreach ($cleanIds as $cid) {
                $cStmt = $pdo->prepare('SELECT * FROM `courses` WHERE `id` = :cid LIMIT 1');
                $cStmt->execute([':cid' => $cid]);
                $course = $cStmt->fetch();
                if (!$course) {
                    $pdo->rollBack();
                    return ['success' => false, 'code' => 404, 'message' => "Course #{$cid} was not found."];
                }
                $pricing = resolveCoursePricing($course, $currency);
                if (!$pricing['is_published']) {
                    $pdo->rollBack();
                    return ['success' => false, 'code' => 422, 'message' => "Course '{$course['title']}' is not currently published for enrollment."];
                }
                if (!$pricing['is_purchasable']) {
                    $pdo->rollBack();
                    return ['success' => false, 'code' => 422, 'message' => "Course '{$course['title']}' has no online payable fee configured."];
                }
                if (($enrolledMap[$cid] ?? '') === 'active') {
                    $pdo->rollBack();
                    return ['success' => false, 'code' => 409, 'message' => "Student already holds an active enrollment for '{$course['title']}'."];
                }

                $origMinor  = $pricing['original_minor'] > 0 ? $pricing['original_minor'] : $pricing['payable_minor'];
                $payMinor   = $pricing['payable_minor'];
                $subtotalMinor += $origMinor;
                $discountMinor += max(0, $origMinor - $payMinor);
                $totalMinor    += $payMinor;

                $items[] = [
                    'course_id'    => $cid,
                    'title'        => (string)$course['title'],
                    'course_code'  => (string)$course['course_code'],
                    'original_dec' => minorUnitsToDecimal($origMinor),
                    'unit_dec'     => minorUnitsToDecimal($payMinor),
                    'unit_minor'   => $payMinor,
                ];
            }

            if ($totalMinor <= 0) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 422, 'message' => 'Payable order amount must be greater than zero.'];
            }

            // 4. Lock pending orders for this account: reuse exact valid match or block overlapping pending orders
            $pendStmt = $pdo->prepare('
                SELECT `id`, `order_ref`, `currency`, `total_amount`, `is_sandbox`
                FROM `orders`
                WHERE `account_id` = :aid AND `status` = "pending"
                ORDER BY `id` DESC
                FOR UPDATE
            ');
            $pendStmt->execute([':aid' => $accountId]);
            $pendingOrders = $pendStmt->fetchAll();

            foreach ($pendingOrders as $po) {
                $pOid = (int)$po['id'];
                $oiStmt = $pdo->prepare('SELECT `course_id` FROM `order_items` WHERE `order_id` = :oid ORDER BY `course_id` ASC');
                $oiStmt->execute([':oid' => $pOid]);
                $poCourseIds = array_map('intval', $oiStmt->fetchAll(PDO::FETCH_COLUMN));
                sort($poCourseIds, SORT_NUMERIC);

                $overlap = array_intersect($cleanIds, $poCourseIds);
                if (empty($overlap)) {
                    continue;
                }

                $sameSet      = ($poCourseIds === $cleanIds);
                $sameCurrency = ((string)$po['currency'] === $currency);
                $sameSandbox  = ((int)$po['is_sandbox'] === 1);
                $sameTotal    = (moneyToMinorUnits((string)$po['total_amount']) === $totalMinor);

                if ($sameSet && $sameCurrency && $sameSandbox && $sameTotal) {
                    $pdo->commit();
                    return [
                        'success'      => true,
                        'reused'       => true,
                        'order_id'     => $pOid,
                        'order_ref'    => (string)$po['order_ref'],
                        'total_amount' => minorUnitsToDecimal($totalMinor),
                        'currency'     => $currency,
                        'is_sandbox'   => true,
                        'message'      => 'Existing pending order reused.',
                    ];
                }

                // If prices drifted or currency changed and no live/pending payment lock exists, expire stale order safely
                $payCntStmt = $pdo->prepare('SELECT COUNT(*) FROM `payments` WHERE `order_id` = :oid AND `status` IN ("succeeded","pending")');
                $payCntStmt->execute([':oid' => $pOid]);
                $activePayCnt = (int)$payCntStmt->fetchColumn();
                if ($sameSet && !$sameTotal && $activePayCnt === 0) {
                    $pdo->prepare('UPDATE `orders` SET `status` = "expired" WHERE `id` = :oid')->execute([':oid' => $pOid]);
                    continue;
                }

                $pdo->rollBack();
                return [
                    'success' => false,
                    'code'    => 409,
                    'message' => "An active pending order ({$po['order_ref']}) already includes one or more selected courses. Complete or cancel it first.",
                ];
            }

            // 5. Insert fresh order & immutable order_items snapshot
            $orderRef = generateOrderRef(true);
            $insOrd = $pdo->prepare('
                INSERT INTO `orders`
                (`order_ref`, `account_id`, `student_id`, `currency`, `subtotal_amount`, `discount_amount`, `total_amount`, `status`, `is_sandbox`, `notes`)
                VALUES (:ref, :aid, :sid, :curr, :sub, :disc, :tot, "pending", 1, :notes)
            ');
            $insOrd->execute([
                ':ref'   => $orderRef,
                ':aid'   => $accountId,
                ':sid'   => $studentDbId > 0 ? $studentDbId : null,
                ':curr'  => $currency,
                ':sub'   => minorUnitsToDecimal($subtotalMinor),
                ':disc'  => minorUnitsToDecimal($discountMinor),
                ':tot'   => minorUnitsToDecimal($totalMinor),
                ':notes' => mb_substr(trim($notes), 0, 500),
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare('
                INSERT INTO `order_items`
                (`order_id`, `course_id`, `course_title_snapshot`, `course_code_snapshot`, `original_price_snapshot`, `unit_price_snapshot`)
                VALUES (:oid, :cid, :title, :code, :orig, :unit)
            ');
            foreach ($items as $it) {
                $insItem->execute([
                    ':oid'   => $orderId,
                    ':cid'   => $it['course_id'],
                    ':title' => mb_substr($it['title'], 0, 255),
                    ':code'  => mb_substr($it['course_code'], 0, 60),
                    ':orig'  => $it['original_dec'],
                    ':unit'  => $it['unit_dec'],
                ]);
            }

            $pdo->commit();
            return [
                'success'      => true,
                'reused'       => false,
                'order_id'     => $orderId,
                'order_ref'    => $orderRef,
                'total_amount' => minorUnitsToDecimal($totalMinor),
                'currency'     => $currency,
                'is_sandbox'   => true,
                'message'      => 'Sandbox order created.',
            ];
        });
    } catch (Throwable $e) {
        logAppError('createCourseOrder failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Unable to create order.'];
    }
}

/**
 * Cancel a student's own pending order cleanly so courses can be re-ordered cleanly.
 */
function cancelPendingOrder(int $orderId, int $accountId): array
{
    if ($orderId <= 0 || $accountId <= 0) {
        return ['success' => false, 'code' => 400, 'message' => 'Invalid order reference.'];
    }
    $pdo = getPdo();
    try {
        return runWithDeadlockRetry($pdo, static function (PDO $pdo) use ($orderId, $accountId): array {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT `id`, `order_ref`, `account_id`, `status` FROM `orders` WHERE `id` = :id LIMIT 1 FOR UPDATE');
            $stmt->execute([':id' => $orderId]);
            $order = $stmt->fetch();
            if (!$order || (int)$order['account_id'] !== $accountId) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 403, 'message' => 'Order not found or unauthorized.'];
            }
            if ((string)$order['status'] !== 'pending') {
                $pdo->rollBack();
                return ['success' => false, 'code' => 409, 'message' => "Only pending orders can be cancelled (current status: {$order['status']})."];
            }
            $pdo->prepare('UPDATE `orders` SET `status` = "cancelled" WHERE `id` = :id')->execute([':id' => $orderId]);
            $pdo->commit();
            return ['success' => true, 'code' => 200, 'order_ref' => (string)$order['order_ref'], 'message' => 'Pending order cancelled.'];
        });
    } catch (Throwable $e) {
        logAppError('cancelPendingOrder failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Unable to cancel order.'];
    }
}

/**
 * Fulfill a paid order inside transaction cleanly and idempotently.
 */
function fulfillPaidOrderInternal(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT * FROM `orders` WHERE `id` = :id LIMIT 1 FOR UPDATE');
    $stmt->execute([':id' => $orderId]);
    $order = $stmt->fetch();
    if (!$order || (string)$order['status'] !== 'paid') {
        return ['success' => false, 'message' => 'Order is not in paid status.'];
    }

    $accountId = (int)$order['account_id'];
    $accStmt   = $pdo->prepare('SELECT * FROM `student_accounts` WHERE `id` = :aid LIMIT 1 FOR UPDATE');
    $accStmt->execute([':aid' => $accountId]);
    $account = $accStmt->fetch();
    if (!$account) {
        return ['success' => false, 'message' => 'Student account not found for order fulfillment.'];
    }

    // Resolve or provision the linked official `students` profile so student_courses remains single source of truth
    $studentDbId = (int)($account['student_id'] ?? $order['student_id'] ?? 0);
    if ($studentDbId <= 0) {
        $studentCode = generateStudentId();
        $insStu = $pdo->prepare('
            INSERT INTO `students` (`student_id`, `name`, `registration_no`, `enrollment_no`, `full_name`, `email`, `mobile`, `registration_date`, `status`)
            VALUES (:code, :name, "", "", :full_name, :email, :mobile, :rdate, "Not Certified")
        ');
        $insStu->execute([
            ':code'      => $studentCode,
            ':name'      => (string)$account['full_name'],
            ':full_name' => (string)$account['full_name'],
            ':email'     => (string)$account['email'],
            ':mobile'    => (string)$account['mobile'],
            ':rdate'     => date('Y-m-d'),
        ]);
        $studentDbId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE `student_accounts` SET `student_id` = :sid WHERE `id` = :aid')->execute([':sid' => $studentDbId, ':aid' => $accountId]);
    }
    $pdo->prepare('UPDATE `orders` SET `student_id` = COALESCE(`student_id`, :sid) WHERE `id` = :oid')->execute([':sid' => $studentDbId, ':oid' => $orderId]);

    $itemStmt = $pdo->prepare('SELECT `course_id` FROM `order_items` WHERE `order_id` = :oid ORDER BY `id` ASC');
    $itemStmt->execute([':oid' => $orderId]);
    $courseIds = array_map('intval', $itemStmt->fetchAll(PDO::FETCH_COLUMN));

    $src = ((int)$order['is_sandbox'] === 1) ? 'sandbox_order' : 'order';
    $grantedCount = 0;
    $skippedCount = 0;

    foreach ($courseIds as $cid) {
        $chkStmt = $pdo->prepare('SELECT `id`, `status` FROM `student_courses` WHERE `student_id` = :sid AND `course_id` = :cid LIMIT 1 FOR UPDATE');
        $chkStmt->execute([':sid' => $studentDbId, ':cid' => $cid]);
        $existing = $chkStmt->fetch();

        if ($existing) {
            // Preserve existing active or admin-revoked/suspended enrollment cleanly without duplicate inserts
            $skippedCount++;
            continue;
        }

        $grantRes = grantCourseEnrollment($studentDbId, $cid, $src, $orderId);
        if (empty($grantRes['success'])) {
            throw new RuntimeException((string)($grantRes['message'] ?? 'Enrollment fulfillment failed.'));
        }
        $grantedCount++;
    }

    $pdo->prepare('UPDATE `orders` SET `fulfilled_at` = COALESCE(`fulfilled_at`, NOW()) WHERE `id` = :oid')->execute([':oid' => $orderId]);
    return ['success' => true, 'student_db_id' => $studentDbId, 'courses_granted' => $grantedCount, 'courses_existing' => $skippedCount];
}

/**
 * Process a sandbox payment simulation attempt.
 * Strictly authorizes student account & order ownership BEFORE checking idempotency keys
 * and validates canonical request_fingerprint to reject parameter tampering / cross-order reuse.
 */
function processSandboxPaymentAttempt(
    int $orderId,
    int $accountId,
    string $outcome = 'succeeded',
    ?string $idempotencyKey = null,
    string $failureReason = '',
    ?int $submittedAmountMinor = null,
    ?int $adminId = null
): array {
    $availability = getCheckoutAvailability();
    if (empty($availability['available']) || ($availability['mode'] ?? '') !== 'sandbox') {
        return ['success' => false, 'code' => 403, 'message' => (string)($availability['reason'] ?? 'Sandbox payments are disabled.')];
    }

    if ($orderId <= 0 || $accountId <= 0) {
        return ['success' => false, 'code' => 400, 'message' => 'Invalid order or account reference.'];
    }

    $validOutcomes = ['succeeded', 'failed', 'pending', 'cancelled', 'expired'];
    if (!in_array($outcome, $validOutcomes, true)) {
        return ['success' => false, 'code' => 422, 'message' => 'Unsupported sandbox payment outcome.'];
    }

    $account = getStudentAccountById($accountId);
    if (!$account || (string)$account['status'] !== 'active') {
        return ['success' => false, 'code' => 403, 'message' => 'Active student account required for payment authorization.'];
    }

    $idem = $idempotencyKey !== null ? trim($idempotencyKey) : null;
    if ($idem === '') {
        $idem = null;
    }
    if ($idem !== null && mb_strlen($idem) > 64) {
        return ['success' => false, 'code' => 422, 'message' => 'Idempotency key must not exceed 64 characters.'];
    }

    $pdo = getPdo();

    try {
        $res = runWithDeadlockRetry($pdo, static function (PDO $pdo) use (
            $orderId,
            $accountId,
            $outcome,
            $idem,
            $failureReason,
            $submittedAmountMinor,
            $availability
        ): array {
            $pdo->beginTransaction();

            // 1. Retrieve & lock order FIRST, verifying ownership BEFORE any idempotency lookup
            $ordStmt = $pdo->prepare('SELECT * FROM `orders` WHERE `id` = :id LIMIT 1 FOR UPDATE');
            $ordStmt->execute([':id' => $orderId]);
            $order = $ordStmt->fetch();

            if (!$order || (int)$order['account_id'] !== $accountId) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 403, 'message' => 'Order not found or unauthorized.'];
            }
            if ((int)$order['is_sandbox'] !== 1) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 403, 'message' => 'Sandbox runner cannot process live orders.'];
            }
            if (strtoupper((string)$order['currency']) !== (string)$availability['currency']) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 422, 'message' => 'Order currency mismatch with configured environment currency.'];
            }

            $expectedMinor      = moneyToMinorUnits((string)$order['total_amount']);
            $submittedCheck     = $submittedAmountMinor ?? $expectedMinor;
            $requestFingerprint = hash('sha256', implode('|', [
                (string)$accountId,
                (string)$orderId,
                $outcome,
                (string)$expectedMinor,
                (string)$submittedCheck,
                strtoupper((string)$order['currency']),
            ]));

            // 2. Scoped Idempotency Verification (AFTER order ownership check)
            if ($idem !== null) {
                $dupStmt = $pdo->prepare('SELECT * FROM `payments` WHERE `idempotency_key` = :ik LIMIT 1 FOR UPDATE');
                $dupStmt->execute([':ik' => $idem]);
                $existingPay = $dupStmt->fetch();

                if ($existingPay) {
                    $sameOwner = ((int)$existingPay['account_id'] === $accountId) && ((int)$existingPay['order_id'] === $orderId);
                    if (!$sameOwner) {
                        $pdo->rollBack();
                        return [
                            'success' => false,
                            'code'    => 409,
                            'message' => 'Idempotency key conflict. Generate a new idempotency key for this request.',
                        ];
                    }

                    $storedFp = (string)($existingPay['request_fingerprint'] ?? '');
                    $matchesFp = $storedFp !== ''
                        ? hash_equals($storedFp, $requestFingerprint)
                        : ((string)$existingPay['status'] === $outcome && moneyToMinorUnits((string)$existingPay['amount']) === $submittedCheck);

                    if (!$matchesFp) {
                        $pdo->rollBack();
                        return [
                            'success' => false,
                            'code'    => 409,
                            'message' => 'Idempotency key was already used with different payment parameters.',
                        ];
                    }

                    $pdo->commit();
                    return [
                        'success'         => true,
                        'code'            => 200,
                        'idempotent'      => true,
                        'payment_id'      => (int)$existingPay['id'],
                        'transaction_ref' => (string)$existingPay['transaction_ref'],
                        'order_status'    => (string)$order['status'],
                        'payment_status'  => (string)$existingPay['status'],
                        'message'         => 'Duplicate request safely ignored (idempotent replay).',
                    ];
                }
            }

            // 3. Enforce strict order state machine (only pending/failed orders accept new payment attempts)
            if (!in_array((string)$order['status'], ['pending', 'failed'], true)) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'code'    => 409,
                    'message' => "Order '{$order['order_ref']}' is already finalized ({$order['status']}) and cannot accept new payment attempts.",
                ];
            }

            // 4. Amount integrity check
            if ($submittedAmountMinor !== null && $submittedAmountMinor !== $expectedMinor) {
                $pdo->rollBack();
                return ['success' => false, 'code' => 422, 'message' => 'Payment amount mismatch against authoritative order total.'];
            }

            $txnRef  = generateTransactionRef(true);
            $payload = json_encode([
                'mode'         => 'SANDBOX_SIMULATION',
                'order_ref'    => $order['order_ref'],
                'outcome'      => $outcome,
                'simulated_at' => date('c'),
            ], JSON_UNESCAPED_SLASHES);

            $insPay = $pdo->prepare('
                INSERT INTO `payments`
                (`transaction_ref`, `idempotency_key`, `request_fingerprint`, `order_id`, `account_id`, `provider`, `payment_mode`, `amount`, `currency`, `status`, `is_sandbox`, `gateway_payload`, `failure_reason`, `verified_at`)
                VALUES (:tref, :ik, :fp, :oid, :aid, "sandbox", "test", :amt, :curr, :st, 1, :payload, :reason, :v_at)
            ');
            $insPay->execute([
                ':tref'    => $txnRef,
                ':ik'      => $idem,
                ':fp'      => $requestFingerprint,
                ':oid'     => $orderId,
                ':aid'     => $accountId,
                ':amt'     => $order['total_amount'],
                ':curr'    => $order['currency'],
                ':st'      => $outcome,
                ':payload' => $payload,
                ':reason'  => $outcome === 'succeeded' ? '' : mb_substr(trim($failureReason ?: "Simulated {$outcome}"), 0, 255),
                ':v_at'    => $outcome === 'succeeded' ? date('Y-m-d H:i:s') : null,
            ]);
            $paymentId = (int)$pdo->lastInsertId();

            $nextOrderStatus = match ($outcome) {
                'succeeded' => 'paid',
                'failed'    => 'failed',
                'cancelled' => 'cancelled',
                'expired'   => 'expired',
                default     => 'pending',
            };

            $pdo->prepare('UPDATE `orders` SET `status` = :st WHERE `id` = :oid')->execute([':st' => $nextOrderStatus, ':oid' => $orderId]);

            $fulfillInfo = null;
            if ($outcome === 'succeeded') {
                $fulfillInfo = fulfillPaidOrderInternal($pdo, $orderId);
            }

            $pdo->commit();
            return [
                'success'         => true,
                'code'            => 200,
                'idempotent'      => false,
                'payment_id'      => $paymentId,
                'transaction_ref' => $txnRef,
                'order_status'    => $nextOrderStatus,
                'payment_status'  => $outcome,
                'fulfillment'     => $fulfillInfo,
                'order_ref'       => (string)$order['order_ref'],
                'message'         => "Sandbox payment recorded as '{$outcome}'.",
            ];
        });

        if (!empty($res['success']) && empty($res['idempotent']) && function_exists('logAdminActivity')) {
            logAdminActivity(
                'sandbox_payment_' . $outcome,
                'order',
                $orderId,
                "[TEST MODE] Order {$res['order_ref']} txn {$res['transaction_ref']} -> {$outcome}.",
                $adminId
            );
        }
        unset($res['order_ref']);
        return $res;
    } catch (PDOException $e) {
        // Handle unique constraint duplicate race gracefully for concurrent identical idempotent attempts
        if ($idem !== null && (string)$e->getCode() === '23000') {
            $dup = $pdo->prepare('SELECT p.*, o.`status` AS ord_status, o.`total_amount`, o.`currency` AS ord_curr FROM `payments` p INNER JOIN `orders` o ON o.`id` = p.`order_id` WHERE p.`idempotency_key` = :ik LIMIT 1');
            $dup->execute([':ik' => $idem]);
            $existing = $dup->fetch();
            if ($existing && (int)$existing['account_id'] === $accountId && (int)$existing['order_id'] === $orderId) {
                $expectedMinor  = moneyToMinorUnits((string)$existing['total_amount']);
                $submittedCheck = $submittedAmountMinor ?? $expectedMinor;
                $fp = hash('sha256', implode('|', [(string)$accountId, (string)$orderId, $outcome, (string)$expectedMinor, (string)$submittedCheck, strtoupper((string)$existing['ord_curr'])]));
                if (!empty($existing['request_fingerprint']) && hash_equals((string)$existing['request_fingerprint'], $fp)) {
                    return [
                        'success'         => true,
                        'code'            => 200,
                        'idempotent'      => true,
                        'payment_id'      => (int)$existing['id'],
                        'transaction_ref' => (string)$existing['transaction_ref'],
                        'order_status'    => (string)$existing['ord_status'],
                        'payment_status'  => (string)$existing['status'],
                        'message'         => 'Duplicate request safely ignored (concurrent idempotent replay).',
                    ];
                }
            }
            return ['success' => false, 'code' => 409, 'message' => 'Idempotency key conflict.'];
        }
        logAppError('processSandboxPaymentAttempt failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Payment processing error.'];
    } catch (Throwable $e) {
        logAppError('processSandboxPaymentAttempt failed: ' . $e->getMessage());
        return ['success' => false, 'code' => 500, 'message' => 'Payment processing error.'];
    }
}

function reconcilePaidOrderEnrollment(int $orderId, int $adminId): array
{
    $pdo = getPdo();
    try {
        $res = runWithDeadlockRetry($pdo, static function (PDO $pdo) use ($orderId): array {
            $pdo->beginTransaction();
            $out = fulfillPaidOrderInternal($pdo, $orderId);
            if (empty($out['success'])) {
                $pdo->rollBack();
                return $out;
            }
            $pdo->commit();
            return $out;
        });
        if (!empty($res['success'])) {
            logAdminActivity('order_reconciled', 'order', $orderId, "Reconciled enrollment fulfillment for order #{$orderId}.", $adminId);
            return ['success' => true, 'message' => 'Enrollment reconciled cleanly for paid order.'];
        }
        return $res;
    } catch (Throwable $e) {
        logAppError('reconcilePaidOrderEnrollment failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to reconcile order enrollment.'];
    }
}

function getOrderWithDetails(int $orderId): ?array
{
    if ($orderId <= 0) {
        return null;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('
        SELECT o.*, sa.`account_code`, sa.`full_name` AS account_name, sa.`email` AS account_email,
               s.`student_id` AS student_code
        FROM `orders` o
        INNER JOIN `student_accounts` sa ON sa.`id` = o.`account_id`
        LEFT JOIN `students` s ON s.`id` = o.`student_id`
        WHERE o.`id` = :id
        LIMIT 1
    ');
    $stmt->execute([':id' => $orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }

    $iStmt = $pdo->prepare('SELECT * FROM `order_items` WHERE `order_id` = :oid ORDER BY `id` ASC');
    $iStmt->execute([':oid' => $orderId]);
    $order['items'] = $iStmt->fetchAll();

    $pStmt = $pdo->prepare('SELECT * FROM `payments` WHERE `order_id` = :oid ORDER BY `id` DESC');
    $pStmt->execute([':oid' => $orderId]);
    $order['payments'] = $pStmt->fetchAll();

    return $order;
}

function listOrdersAdmin(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];
    if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'], true)) {
        $where[] = 'o.`status` = :st';
        $params[':st'] = $filters['status'];
    }
    if (isset($filters['is_sandbox']) && ($filters['is_sandbox'] === '0' || $filters['is_sandbox'] === '1')) {
        $where[] = 'o.`is_sandbox` = :sbx';
        $params[':sbx'] = (int)$filters['is_sandbox'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(o.`order_ref` LIKE :s1 OR sa.`full_name` LIKE :s2 OR sa.`email` LIKE :s3 OR sa.`account_code` LIKE :s4)';
        for ($i = 1; $i <= 4; $i++) {
            $params[":s{$i}"] = $s;
        }
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `orders` o INNER JOIN `student_accounts` sa ON sa.`id` = o.`account_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT o.*, sa.`account_code`, sa.`full_name` AS account_name, sa.`email` AS account_email,
                   (SELECT COUNT(*) FROM `order_items` oi WHERE oi.`order_id` = o.`id`) AS items_count,
                   (SELECT COUNT(*) FROM `payments` p WHERE p.`order_id` = o.`id`) AS payments_count
            FROM `orders` o
            INNER JOIN `student_accounts` sa ON sa.`id` = o.`account_id`
            WHERE {$whereSql}
            ORDER BY o.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

function listPaymentsAdmin(array $filters = [], int $page = 1, int $limit = 20): array
{
    $pdo    = getPdo();
    $page   = max(1, $page);
    $limit  = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $where  = ['1=1'];
    $params = [];
    if (!empty($filters['status']) && in_array($filters['status'], ['pending', 'succeeded', 'failed', 'cancelled', 'expired', 'refunded'], true)) {
        $where[] = 'p.`status` = :st';
        $params[':st'] = $filters['status'];
    }
    if (isset($filters['is_sandbox']) && ($filters['is_sandbox'] === '0' || $filters['is_sandbox'] === '1')) {
        $where[] = 'p.`is_sandbox` = :sbx';
        $params[':sbx'] = (int)$filters['is_sandbox'];
    }
    if (!empty($filters['search'])) {
        $s = '%' . trim((string)$filters['search']) . '%';
        $where[] = '(p.`transaction_ref` LIKE :s1 OR o.`order_ref` LIKE :s2 OR sa.`full_name` LIKE :s3 OR sa.`email` LIKE :s4)';
        for ($i = 1; $i <= 4; $i++) {
            $params[":s{$i}"] = $s;
        }
    }

    $whereSql  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `payments` p INNER JOIN `orders` o ON o.`id` = p.`order_id` INNER JOIN `student_accounts` sa ON sa.`id` = p.`account_id` WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $sql = "SELECT p.*, o.`order_ref`, sa.`account_code`, sa.`full_name` AS account_name, sa.`email` AS account_email
            FROM `payments` p
            INNER JOIN `orders` o ON o.`id` = p.`order_id`
            INNER JOIN `student_accounts` sa ON sa.`id` = p.`account_id`
            WHERE {$whereSql}
            ORDER BY p.`id` DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'limit' => $limit];
}

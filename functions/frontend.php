<?php
declare(strict_types=1);

/**
 * Frontend Content Management Functions (Company Details, Gallery, Hero, About)
 */

function getCompanyDetails(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `company_details` LIMIT 1');
    $stmt->execute();
    $row  = $stmt->fetch();
    if (!$row) {
        return [];
    }
    $decoded = json_decode((string)($row['website'] ?? ''), true);
    $row['websites'] = is_array($decoded) ? $decoded : (($row['website'] !== '') ? [$row['website']] : []);
    return $row;
}

function saveCompanyDetails(array $data, ?string $logoFile = null): bool
{
    $pdo     = getPdo();
    $name    = normalizeText($data['name'] ?? '', 255);
    $mobile  = (string)preg_replace('/[^0-9+ \-()]/', '', trim((string)($data['mobile'] ?? '')));
    $email   = trim((string)($data['email'] ?? ''));
    $address = trim((string)($data['address'] ?? ''));

    $urls = [];
    if (!empty($data['websites']) && is_array($data['websites'])) {
        foreach ($data['websites'] as $u) {
            $u = trim((string)$u);
            if ($u !== '') {
                $urls[] = $u;
            }
        }
    }
    $website  = json_encode($urls, JSON_UNESCAPED_SLASHES) ?: '[]';
    $existing = getCompanyDetails();
    $oldLogo  = (string)($existing['logo'] ?? '');
    $logo     = $logoFile ?: $oldLogo;

    if (empty($existing)) {
        $stmt = $pdo->prepare('INSERT INTO `company_details` (`name`, `mobile`, `email`, `website`, `address`, `logo`) VALUES (:name, :mobile, :email, :website, :address, :logo)');
        return $stmt->execute([
            ':name'    => $name,
            ':mobile'  => $mobile,
            ':email'   => $email,
            ':website' => $website,
            ':address' => $address,
            ':logo'    => $logo,
        ]);
    }

    $stmt = $pdo->prepare('UPDATE `company_details` SET `name` = :name, `mobile` = :mobile, `email` = :email, `website` = :website, `address` = :address, `logo` = :logo WHERE `id` = :id');
    $ok = $stmt->execute([
        ':name'    => $name,
        ':mobile'  => $mobile,
        ':email'   => $email,
        ':website' => $website,
        ':address' => $address,
        ':logo'    => $logo,
        ':id'      => (int)$existing['id'],
    ]);

    if ($ok && $logoFile && $oldLogo !== '' && $oldLogo !== $logoFile) {
        safeUnlinkUpload('company', $oldLogo);
    }
    return $ok;
}

function getGalleryImages(bool $activeOnly = false): array
{
    $pdo  = getPdo();
    $stmt = $activeOnly
        ? $pdo->prepare('SELECT * FROM `gallery` WHERE `is_active` = 1 ORDER BY `id` DESC')
        : $pdo->prepare('SELECT * FROM `gallery` ORDER BY `id` DESC');
    $stmt->execute();
    return $stmt->fetchAll();
}

function addGalleryImage(string $caption, string $imageFile): int
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('INSERT INTO `gallery` (`caption`, `image`, `is_active`) VALUES (:caption, :image, 1)');
    $stmt->execute([
        ':caption' => normalizeText($caption, 255),
        ':image'   => $imageFile,
    ]);
    return (int)$pdo->lastInsertId();
}

function deleteGalleryImage(int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT `image` FROM `gallery` WHERE `id` = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    $del = $pdo->prepare('DELETE FROM `gallery` WHERE `id` = :id');
    $ok  = $del->execute([':id' => $id]);

    if ($ok && $row && !empty($row['image'])) {
        $refStmt = $pdo->prepare('SELECT COUNT(*) FROM `gallery` WHERE `image` = :img AND `id` != :id');
        $refStmt->execute([':img' => (string)$row['image'], ':id' => $id]);
        if ((int)$refStmt->fetchColumn() === 0) {
            safeUnlinkUpload('gallery', (string)$row['image']);
        }
    }
    return $ok;
}

function updateGalleryImage(int $id, string $caption, ?string $newImageFile = null): bool
{
    if ($id <= 0) {
        return false;
    }
    $pdo     = getPdo();
    $caption = normalizeText($caption, 255);

    if ($newImageFile !== null && $newImageFile !== '') {
        $oldStmt = $pdo->prepare('SELECT `image` FROM `gallery` WHERE `id` = :id LIMIT 1');
        $oldStmt->execute([':id' => $id]);
        $oldRow = $oldStmt->fetch();

        $stmt = $pdo->prepare('UPDATE `gallery` SET `caption` = :caption, `image` = :image WHERE `id` = :id');
        $ok   = $stmt->execute([':caption' => $caption, ':image' => $newImageFile, ':id' => $id]);

        if ($ok && $oldRow && !empty($oldRow['image']) && $oldRow['image'] !== $newImageFile) {
            safeUnlinkUpload('gallery', (string)$oldRow['image']);
        }
        return $ok;
    }

    $stmt = $pdo->prepare('UPDATE `gallery` SET `caption` = :caption WHERE `id` = :id');
    return $stmt->execute([':caption' => $caption, ':id' => $id]);
}

function toggleGalleryStatus(int $id, int $status): bool
{
    if ($id <= 0) {
        return false;
    }
    $pdo  = getPdo();
    $stmt = $pdo->prepare('UPDATE `gallery` SET `is_active` = :status WHERE `id` = :id');
    return $stmt->execute([':status' => $status ? 1 : 0, ':id' => $id]);
}

function getHeroSection(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `hero_section` LIMIT 1');
    $stmt->execute();
    $row  = $stmt->fetch();
    return $row ?: [];
}

function saveHeroSection(array $data, ?string $imageFile = null): bool
{
    $pdo         = getPdo();
    $heading     = normalizeText($data['heading'] ?? '', 255);
    $subheading  = normalizeText($data['subheading'] ?? '', 255);
    $description = trim((string)($data['description'] ?? ''));
    $existing    = getHeroSection();
    $oldImage    = (string)($existing['image'] ?? '');
    $image       = $oldImage;

    if (!empty($data['remove_image'])) {
        $image = '';
    } elseif ($imageFile !== null && $imageFile !== '') {
        $image = $imageFile;
    }

    if (empty($existing)) {
        $stmt = $pdo->prepare('INSERT INTO `hero_section` (`heading`, `subheading`, `description`, `image`) VALUES (:heading, :subheading, :description, :image)');
        return $stmt->execute([
            ':heading'     => $heading,
            ':subheading'  => $subheading,
            ':description' => $description,
            ':image'       => $image,
        ]);
    }

    $stmt = $pdo->prepare('UPDATE `hero_section` SET `heading` = :heading, `subheading` = :subheading, `description` = :description, `image` = :image WHERE `id` = :id');
    $ok = $stmt->execute([
        ':heading'     => $heading,
        ':subheading'  => $subheading,
        ':description' => $description,
        ':image'       => $image,
        ':id'          => (int)$existing['id'],
    ]);

    if ($ok && $oldImage !== '' && $oldImage !== $image) {
        safeUnlinkUpload('hero', $oldImage);
    }
    return $ok;
}

function getAbout(): array
{
    $pdo  = getPdo();
    $stmt = $pdo->prepare('SELECT * FROM `about` LIMIT 1');
    $stmt->execute();
    $row  = $stmt->fetch();
    if (!$row) {
        return [];
    }
    $row['features'] = json_decode((string)($row['features'] ?? '[]'), true) ?: [];
    $row['stats']    = json_decode((string)($row['stats'] ?? '[]'), true) ?: [];
    $row['partners'] = json_decode((string)($row['partners'] ?? '[]'), true) ?: [];
    return $row;
}

function normalizeJsonArrayField(mixed $raw): string
{
    if (is_array($raw)) {
        return json_encode($raw, JSON_UNESCAPED_SLASHES) ?: '[]';
    }
    $str = trim((string)($raw ?? ''));
    if ($str === '') {
        return '[]';
    }
    $decoded = json_decode($str, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return json_encode($decoded, JSON_UNESCAPED_SLASHES) ?: '[]';
    }
    return '[]';
}

function saveAbout(array $data): bool
{
    $pdo             = getPdo();
    $title           = normalizeText($data['title'] ?? '', 255);
    $title2          = normalizeText($data['title2'] ?? '', 255);
    $description     = trim((string)($data['description'] ?? ''));
    $features        = normalizeJsonArrayField($data['features'] ?? '[]');
    $stats           = normalizeJsonArrayField($data['stats'] ?? '[]');
    $sectionBadge    = normalizeText($data['section_badge'] ?? '', 255);
    $sectionTitle    = normalizeText($data['section_title'] ?? '', 255);
    $sectionSubtitle = trim((string)($data['section_subtitle'] ?? ''));
    $partnersTitle   = normalizeText($data['partners_title'] ?? '', 255);
    $partners        = normalizeJsonArrayField($data['partners'] ?? '[]');
    $existing        = getAbout();

    if (empty($existing)) {
        $stmt = $pdo->prepare('INSERT INTO `about` (`title`, `title2`, `description`, `features`, `stats`, `section_badge`, `section_title`, `section_subtitle`, `partners_title`, `partners`) VALUES (:title, :title2, :description, :features, :stats, :section_badge, :section_title, :section_subtitle, :partners_title, :partners)');
        return $stmt->execute([
            ':title'            => $title,
            ':title2'           => $title2,
            ':description'      => $description,
            ':features'         => $features,
            ':stats'            => $stats,
            ':section_badge'    => $sectionBadge,
            ':section_title'    => $sectionTitle,
            ':section_subtitle' => $sectionSubtitle,
            ':partners_title'   => $partnersTitle,
            ':partners'         => $partners,
        ]);
    }

    $stmt = $pdo->prepare('UPDATE `about` SET `title` = :title, `title2` = :title2, `description` = :description, `features` = :features, `stats` = :stats, `section_badge` = :section_badge, `section_title` = :section_title, `section_subtitle` = :section_subtitle, `partners_title` = :partners_title, `partners` = :partners WHERE `id` = :id');
    return $stmt->execute([
        ':title'            => $title,
        ':title2'           => $title2,
        ':description'      => $description,
        ':features'         => $features,
        ':stats'            => $stats,
        ':section_badge'    => $sectionBadge,
        ':section_title'    => $sectionTitle,
        ':section_subtitle' => $sectionSubtitle,
        ':partners_title'   => $partnersTitle,
        ':partners'         => $partners,
        ':id'               => (int)$existing['id'],
    ]);
}

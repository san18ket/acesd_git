<?php
declare(strict_types=1);

/**
 * Approved Institutional Policy Content Registry
 * Preserved cleanly for future public frontend integration.
 */
function getApprovedInstitutionalPolicies(): array
{
    return [
        'privacy' => [
            'title'    => 'Privacy Policy',
            'eyebrow'  => 'Data Protection & Privacy',
            'intro'    => 'How information submitted through our public inquiry and verification services is handled.',
            'sections' => [
                [
                    'heading' => '1. Information Collected via Public Forms',
                    'body'    => 'When you submit an admission inquiry through the registration form, the portal collects your name, contact details, address, date of birth, gender, optional profile photograph, and selected course preferences strictly for candidate registration review.',
                ],
                [
                    'heading' => '2. Public Verification Privacy Protections',
                    'body'    => 'Public student and certificate verification lookups display only the credential verification fields required to confirm authenticity. Personal email addresses and phone numbers are masked on public verification responses, and student profile photos are served only through short-lived HMAC-signed verification links.',
                ],
                [
                    'heading' => '3. Administrative Access & Security',
                    'body'    => 'Student records, admission inquiries, and issued certificates are managed solely by authorized administrators over authenticated sessions protected by CSRF tokens and server-side validation.',
                ],
            ],
        ],
        'terms' => [
            'title'    => 'Terms of Use',
            'eyebrow'  => 'Portal Terms',
            'intro'    => 'Guidelines governing the use of the public course catalogue, admission inquiry form, and credential verification registry.',
            'sections' => [
                [
                    'heading' => '1. Portal Purpose',
                    'body'    => 'This portal provides official course information, authorised centre listings, candidate admission inquiries, and online student and certificate verification.',
                ],
                [
                    'heading' => '2. Accuracy of Submitted Inquiries',
                    'body'    => 'Applicants submitting admission inquiries must provide accurate candidate information. Provisional application reference numbers confirm inquiry receipt only and do not constitute final enrollment until reviewed by the admissions desk.',
                ],
                [
                    'heading' => '3. Credential Verification Usage',
                    'body'    => 'Verification records are provided solely for confirming the authenticity and active status of student enrollments and issued certificates.',
                ],
            ],
        ],
        'refund' => [
            'title'    => 'Fee & Refund Information',
            'eyebrow'  => 'Fee Transparency',
            'intro'    => 'Fee display and inquiry clarification for programmes listed on this portal.',
            'sections' => [
                [
                    'heading' => '1. Published Programme Fees',
                    'body'    => 'Course fees displayed on the catalogue and course detail pages reflect currently configured institutional programme fees. Where a programme fee is listed as "Fee on Inquiry", candidates should contact the admissions office or an authorised centre for exact fee details.',
                ],
                [
                    'heading' => '2. Online Payment Availability',
                    'body'    => 'All official fee settlements and applicable refund requests are processed strictly against verified transaction records and institutional policy.',
                ],
                [
                    'heading' => '3. Fee & Refund Inquiries',
                    'body'    => 'For official fee receipts, cancellation rules, or refund assistance, please contact the institution secretariat.',
                ],
            ],
        ],
    ];
}

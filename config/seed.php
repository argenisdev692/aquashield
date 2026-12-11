<?php

declare(strict_types=1);

return [

    /*
     * Local/testing demo users only. UserSeeder returns immediately outside
     * local/testing and when this value is empty. Never set it in a shared
     * environment; production administrators are provisioned explicitly.
     */
    'user_password' => env('SEED_USER_PASSWORD'),

    /*
     * One value for the first demo SUPER_ADMIN (UserSeeder) and the demo
     * CompanyData owner. The second SUPER_ADMIN stays hardcoded in UserSeeder.
     * When null/empty, UserSeeder's built-in demo owner is used and
     * CompanyDataSeeder falls back to the first active SUPER_ADMIN.
     */
    'company_owner_email' => env('SEED_COMPANY_OWNER_EMAIL'),

    /*
     * Public adjusters with their own documents. UserSeeder creates them as local
     * demo accounts and DocumentTemplateSeeder gives each one their files, matched
     * by this address. Set the real ones before seeding anywhere shared; the
     * `.test` defaults can never receive mail.
     */
    'public_adjusters' => [
        'michael' => env('SEED_ADJUSTER_MICHAEL_EMAIL') ?: 'michael.adjuster@aquashield.test',
        'rafael' => env('SEED_ADJUSTER_RAFAEL_EMAIL') ?: 'rafael.adjuster@aquashield.test',
    ],

    /* Folder DocumentTemplateSeeder reads the agreement files from. */
    'document_templates_path' => base_path('docs/ORDEN-DOCUMENTS-TEMPLATES'),

];

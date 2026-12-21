<?php

declare(strict_types=1);
use App\Providers\AppServiceProvider;
use App\Providers\ConsoleServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\TelescopeServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;
use Modules\AccessControl\Providers\AccessControlServiceProvider;
use Modules\ActivityLog\Providers\ActivityLogServiceProvider;
use Modules\AllianceCompanies\Providers\AllianceCompaniesServiceProvider;
use Modules\Backups\Providers\BackupsServiceProvider;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Campaigns\Providers\CampaignServiceProvider;
use Modules\CauseOfLosses\Providers\CauseOfLossesServiceProvider;
use Modules\Claims\Providers\ClaimsServiceProvider;
use Modules\ClaimStatuses\Providers\ClaimStatusesServiceProvider;
use Modules\CompanyData\Providers\CompanyServiceProvider;
use Modules\ContactSupport\Providers\ContactSupportServiceProvider;
use Modules\Customers\Providers\CustomersServiceProvider;
use Modules\DocumentTemplates\Providers\DocumentTemplatesServiceProvider;
use Modules\EmailData\Providers\EmailDataServiceProvider;
use Modules\Estimates\Providers\EstimatesServiceProvider;
use Modules\Invoices\Providers\InvoicesServiceProvider;
use Modules\EsxFiles\Providers\EsxFilesServiceProvider;
use Modules\InsuranceCompanies\Providers\InsuranceCompaniesServiceProvider;
use Modules\LeadAppointment\Providers\LeadAppointmentServiceProvider;
use Modules\MortgageCompanies\Providers\MortgageCompaniesServiceProvider;
use Modules\Portfolios\Providers\PortfoliosServiceProvider;
use Modules\Post\Providers\PostServiceProvider;
use Modules\Products\Providers\ProductsServiceProvider;
use Modules\PublicCompanies\Providers\PublicCompaniesServiceProvider;
use Modules\ScopeSheets\Providers\ScopeSheetsServiceProvider;
use Modules\ServiceCategories\Providers\ServiceCategoriesServiceProvider;
use Modules\SocialMedia\Providers\SocialMediaServiceProvider;
use Modules\TaxDocuments\Providers\TaxDocumentsServiceProvider;
use Modules\TypeDamages\Providers\TypeDamagesServiceProvider;
use Modules\Users\Providers\UsersServiceProvider;
use Modules\Zones\Providers\ZonesServiceProvider;
use Shared\Providers\SharedServiceProvider;

return [
    AppServiceProvider::class,
    ConsoleServiceProvider::class,
    FortifyServiceProvider::class,
    TelescopeServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
    AccessControlServiceProvider::class,
    ActivityLogServiceProvider::class,
    BackupsServiceProvider::class,
    BlogServiceProvider::class,
    CampaignServiceProvider::class,
    CompanyServiceProvider::class,
    ContactSupportServiceProvider::class,
    LeadAppointmentServiceProvider::class,
    PostServiceProvider::class,
    SocialMediaServiceProvider::class,
    UsersServiceProvider::class,
    ZonesServiceProvider::class,
    ClaimStatusesServiceProvider::class,
    EmailDataServiceProvider::class,
    SharedServiceProvider::class,
    InsuranceCompaniesServiceProvider::class,
    TypeDamagesServiceProvider::class,
    CauseOfLossesServiceProvider::class,
    ServiceCategoriesServiceProvider::class,
    PublicCompaniesServiceProvider::class,
    AllianceCompaniesServiceProvider::class,
    MortgageCompaniesServiceProvider::class,
    ProductsServiceProvider::class,
    PortfoliosServiceProvider::class,
    DocumentTemplatesServiceProvider::class,
    TaxDocumentsServiceProvider::class,
    EsxFilesServiceProvider::class,
    CustomersServiceProvider::class,
    ClaimsServiceProvider::class,
    ScopeSheetsServiceProvider::class,
    EstimatesServiceProvider::class,
    InvoicesServiceProvider::class,
];

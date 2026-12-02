<?php

declare(strict_types=1);
use App\Providers\AppServiceProvider;
use App\Providers\ConsoleServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\TelescopeServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;
use Modules\AccessControl\Providers\AccessControlServiceProvider;
use Modules\ActivityLog\Providers\ActivityLogServiceProvider;
use Modules\Backups\Providers\BackupsServiceProvider;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Campaigns\Providers\CampaignServiceProvider;
use Modules\CompanyData\Providers\CompanyServiceProvider;
use Modules\ContactSupport\Providers\ContactSupportServiceProvider;
use Modules\LeadAppointment\Providers\LeadAppointmentServiceProvider;
use Modules\Post\Providers\PostServiceProvider;
use Modules\SocialMedia\Providers\SocialMediaServiceProvider;
use Modules\Users\Providers\UsersServiceProvider;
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
    SharedServiceProvider::class,
];

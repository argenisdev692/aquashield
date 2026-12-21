<?php

declare(strict_types=1);

namespace Shared\Domain\Enums;

/**
 * Capability names used by the authorization code.
 *
 * The seeder still creates the whole application permission matrix; this enum
 * is the single source for the names that appear in a route middleware, policy,
 * form request or controller capability. A typo can no longer silently drift
 * between those layers.
 */
enum Permission: string
{
    case ViewAnyUser = 'VIEW_ANY_USER';
    case ViewUser = 'VIEW_USER';
    case CreateUser = 'CREATE_USER';
    case UpdateUser = 'UPDATE_USER';
    case DeleteUser = 'DELETE_USER';
    case RestoreUser = 'RESTORE_USER';
    case BulkDeleteUser = 'BULK_DELETE_USER';
    case BulkRestoreUser = 'BULK_RESTORE_USER';
    case ExportUser = 'EXPORT_USER';
    case AssignRolesUser = 'ASSIGN_ROLES_USER';
    case AssignPermissionsUser = 'ASSIGN_PERMISSIONS_USER';

    case ViewAnyRole = 'VIEW_ANY_ROLE';
    case CreateRole = 'CREATE_ROLE';
    case UpdateRole = 'UPDATE_ROLE';
    case DeleteRole = 'DELETE_ROLE';
    case ExportRole = 'EXPORT_ROLE';

    case ViewAnyPermission = 'VIEW_ANY_PERMISSION';
    case CreatePermission = 'CREATE_PERMISSION';
    case UpdatePermission = 'UPDATE_PERMISSION';
    case DeletePermission = 'DELETE_PERMISSION';
    case ExportPermission = 'EXPORT_PERMISSION';

    case ViewAnyActivityLog = 'VIEW_ANY_ACTIVITY_LOGS';
    case ViewActivityLog = 'VIEW_ACTIVITY_LOGS';
    case ExportActivityLog = 'EXPORT_ACTIVITY_LOGS';

    case ViewAnyContactSupport = 'VIEW_ANY_CONTACT_SUPPORT';
    case ViewContactSupport = 'VIEW_CONTACT_SUPPORT';
    case UpdateContactSupport = 'UPDATE_CONTACT_SUPPORT';
    case DeleteContactSupport = 'DELETE_CONTACT_SUPPORT';
    case RestoreContactSupport = 'RESTORE_CONTACT_SUPPORT';
    case BulkDeleteContactSupport = 'BULK_DELETE_CONTACT_SUPPORT';
    case BulkRestoreContactSupport = 'BULK_RESTORE_CONTACT_SUPPORT';

    case ViewAnyBlogCategory = 'VIEW_ANY_BLOG_CATEGORY';
    case ViewBlogCategory = 'VIEW_BLOG_CATEGORY';
    case CreateBlogCategory = 'CREATE_BLOG_CATEGORY';
    case UpdateBlogCategory = 'UPDATE_BLOG_CATEGORY';
    case DeleteBlogCategory = 'DELETE_BLOG_CATEGORY';
    case RestoreBlogCategory = 'RESTORE_BLOG_CATEGORY';
    case BulkDeleteBlogCategory = 'BULK_DELETE_BLOG_CATEGORY';
    case BulkRestoreBlogCategory = 'BULK_RESTORE_BLOG_CATEGORY';
    case ExportBlogCategory = 'EXPORT_BLOG_CATEGORY';

    case ViewAnyPost = 'VIEW_ANY_POST';
    case ViewPost = 'VIEW_POST';
    case CreatePost = 'CREATE_POST';
    case UpdatePost = 'UPDATE_POST';
    case DeletePost = 'DELETE_POST';
    case RestorePost = 'RESTORE_POST';
    case BulkDeletePost = 'BULK_DELETE_POST';
    case BulkRestorePost = 'BULK_RESTORE_POST';
    case ExportPost = 'EXPORT_POST';

    case ViewAnySocialMedia = 'VIEW_ANY_SOCIAL_MEDIA';
    case ViewSocialMedia = 'VIEW_SOCIAL_MEDIA';
    case CreateSocialMedia = 'CREATE_SOCIAL_MEDIA';
    case UpdateSocialMedia = 'UPDATE_SOCIAL_MEDIA';
    case DeleteSocialMedia = 'DELETE_SOCIAL_MEDIA';
    case RestoreSocialMedia = 'RESTORE_SOCIAL_MEDIA';
    case BulkDeleteSocialMedia = 'BULK_DELETE_SOCIAL_MEDIA';
    case BulkRestoreSocialMedia = 'BULK_RESTORE_SOCIAL_MEDIA';
    case ExportSocialMedia = 'EXPORT_SOCIAL_MEDIA';
    case PublishSocialMedia = 'PUBLISH_SOCIAL_MEDIA';

    case ViewAnyCampaign = 'VIEW_ANY_CAMPAIGNS';
    case ViewCampaign = 'VIEW_CAMPAIGNS';
    case CreateCampaign = 'CREATE_CAMPAIGNS';
    case UpdateCampaign = 'UPDATE_CAMPAIGNS';
    case DeleteCampaign = 'DELETE_CAMPAIGNS';
    case RestoreCampaign = 'RESTORE_CAMPAIGNS';
    case BulkDeleteCampaign = 'BULK_DELETE_CAMPAIGNS';
    case BulkRestoreCampaign = 'BULK_RESTORE_CAMPAIGNS';
    case ExportCampaign = 'EXPORT_CAMPAIGNS';
    case PublishCampaign = 'PUBLISH_CAMPAIGNS';
    case GenerateCampaign = 'GENERATE_CAMPAIGNS';

    case ViewAnyBackup = 'VIEW_ANY_BACKUPS';
    case ViewBackup = 'VIEW_BACKUPS';
    case DownloadBackup = 'DOWNLOAD_BACKUPS';
    case CreateBackup = 'CREATE_BACKUPS';
    case DeleteBackup = 'DELETE_BACKUPS';
    case RestoreBackup = 'RESTORE_BACKUPS';
    case BulkDeleteBackup = 'BULK_DELETE_BACKUPS';
    case BulkRestoreBackup = 'BULK_RESTORE_BACKUPS';
    case ExportBackup = 'EXPORT_BACKUPS';

    case ViewAnyLead = 'VIEW_ANY_LEAD';
    case ViewLead = 'VIEW_LEAD';
    case CreateLead = 'CREATE_LEAD';
    case UpdateLead = 'UPDATE_LEAD';
    case DeleteLead = 'DELETE_LEAD';
    case RestoreLead = 'RESTORE_LEAD';
    case BulkDeleteLead = 'BULK_DELETE_LEAD';
    case BulkRestoreLead = 'BULK_RESTORE_LEAD';
    case ExportLead = 'EXPORT_LEAD';

    case ViewAnyAppointment = 'VIEW_ANY_APPOINTMENT';
    case ViewAppointment = 'VIEW_APPOINTMENT';
    case CreateAppointment = 'CREATE_APPOINTMENT';
    case UpdateAppointment = 'UPDATE_APPOINTMENT';
    case DeleteAppointment = 'DELETE_APPOINTMENT';
    case RestoreAppointment = 'RESTORE_APPOINTMENT';
    case BulkDeleteAppointment = 'BULK_DELETE_APPOINTMENT';
    case BulkRestoreAppointment = 'BULK_RESTORE_APPOINTMENT';
    case ExportAppointment = 'EXPORT_APPOINTMENT';

    case ViewAnyAvailabilityRule = 'VIEW_ANY_AVAILABILITY_RULE';
    case CreateAvailabilityRule = 'CREATE_AVAILABILITY_RULE';
    case UpdateAvailabilityRule = 'UPDATE_AVAILABILITY_RULE';
    case DeleteAvailabilityRule = 'DELETE_AVAILABILITY_RULE';
    case RestoreAvailabilityRule = 'RESTORE_AVAILABILITY_RULE';
    case BulkDeleteAvailabilityRule = 'BULK_DELETE_AVAILABILITY_RULE';
    case BulkRestoreAvailabilityRule = 'BULK_RESTORE_AVAILABILITY_RULE';

    case ViewAnyAvailabilityException = 'VIEW_ANY_AVAILABILITY_EXCEPTION';
    case CreateAvailabilityException = 'CREATE_AVAILABILITY_EXCEPTION';
    case UpdateAvailabilityException = 'UPDATE_AVAILABILITY_EXCEPTION';
    case DeleteAvailabilityException = 'DELETE_AVAILABILITY_EXCEPTION';
    case RestoreAvailabilityException = 'RESTORE_AVAILABILITY_EXCEPTION';
    case BulkDeleteAvailabilityException = 'BULK_DELETE_AVAILABILITY_EXCEPTION';
    case BulkRestoreAvailabilityException = 'BULK_RESTORE_AVAILABILITY_EXCEPTION';
    case ExportAvailabilityException = 'EXPORT_AVAILABILITY_EXCEPTION';

    case ViewAnyInsuranceCompany = 'VIEW_ANY_INSURANCE_COMPANY';
    case ViewInsuranceCompany = 'VIEW_INSURANCE_COMPANY';
    case CreateInsuranceCompany = 'CREATE_INSURANCE_COMPANY';
    case UpdateInsuranceCompany = 'UPDATE_INSURANCE_COMPANY';
    case DeleteInsuranceCompany = 'DELETE_INSURANCE_COMPANY';
    case RestoreInsuranceCompany = 'RESTORE_INSURANCE_COMPANY';
    case BulkDeleteInsuranceCompany = 'BULK_DELETE_INSURANCE_COMPANY';
    case BulkRestoreInsuranceCompany = 'BULK_RESTORE_INSURANCE_COMPANY';

    case ViewAnyTypeDamage = 'VIEW_ANY_TYPE_DAMAGE';
    case ViewTypeDamage = 'VIEW_TYPE_DAMAGE';
    case CreateTypeDamage = 'CREATE_TYPE_DAMAGE';
    case UpdateTypeDamage = 'UPDATE_TYPE_DAMAGE';
    case DeleteTypeDamage = 'DELETE_TYPE_DAMAGE';
    case RestoreTypeDamage = 'RESTORE_TYPE_DAMAGE';
    case BulkDeleteTypeDamage = 'BULK_DELETE_TYPE_DAMAGE';
    case BulkRestoreTypeDamage = 'BULK_RESTORE_TYPE_DAMAGE';

    case ViewAnyCauseOfLoss = 'VIEW_ANY_CAUSE_OF_LOSS';
    case ViewCauseOfLoss = 'VIEW_CAUSE_OF_LOSS';
    case CreateCauseOfLoss = 'CREATE_CAUSE_OF_LOSS';
    case UpdateCauseOfLoss = 'UPDATE_CAUSE_OF_LOSS';
    case DeleteCauseOfLoss = 'DELETE_CAUSE_OF_LOSS';
    case RestoreCauseOfLoss = 'RESTORE_CAUSE_OF_LOSS';
    case BulkDeleteCauseOfLoss = 'BULK_DELETE_CAUSE_OF_LOSS';
    case BulkRestoreCauseOfLoss = 'BULK_RESTORE_CAUSE_OF_LOSS';

    case ViewAnyServiceCategory = 'VIEW_ANY_SERVICE_CATEGORY';
    case ViewServiceCategory = 'VIEW_SERVICE_CATEGORY';
    case CreateServiceCategory = 'CREATE_SERVICE_CATEGORY';
    case UpdateServiceCategory = 'UPDATE_SERVICE_CATEGORY';
    case DeleteServiceCategory = 'DELETE_SERVICE_CATEGORY';
    case RestoreServiceCategory = 'RESTORE_SERVICE_CATEGORY';
    case BulkDeleteServiceCategory = 'BULK_DELETE_SERVICE_CATEGORY';
    case BulkRestoreServiceCategory = 'BULK_RESTORE_SERVICE_CATEGORY';

    case ViewAnyPublicCompany = 'VIEW_ANY_PUBLIC_COMPANY';
    case ViewPublicCompany = 'VIEW_PUBLIC_COMPANY';
    case CreatePublicCompany = 'CREATE_PUBLIC_COMPANY';
    case UpdatePublicCompany = 'UPDATE_PUBLIC_COMPANY';
    case DeletePublicCompany = 'DELETE_PUBLIC_COMPANY';
    case RestorePublicCompany = 'RESTORE_PUBLIC_COMPANY';
    case BulkDeletePublicCompany = 'BULK_DELETE_PUBLIC_COMPANY';
    case BulkRestorePublicCompany = 'BULK_RESTORE_PUBLIC_COMPANY';

    case ViewAnyAllianceCompany = 'VIEW_ANY_ALLIANCE_COMPANY';
    case ViewAllianceCompany = 'VIEW_ALLIANCE_COMPANY';
    case CreateAllianceCompany = 'CREATE_ALLIANCE_COMPANY';
    case UpdateAllianceCompany = 'UPDATE_ALLIANCE_COMPANY';
    case DeleteAllianceCompany = 'DELETE_ALLIANCE_COMPANY';
    case RestoreAllianceCompany = 'RESTORE_ALLIANCE_COMPANY';
    case BulkDeleteAllianceCompany = 'BULK_DELETE_ALLIANCE_COMPANY';
    case BulkRestoreAllianceCompany = 'BULK_RESTORE_ALLIANCE_COMPANY';

    case ViewAnyMortgageCompany = 'VIEW_ANY_MORTGAGE_COMPANY';
    case ViewMortgageCompany = 'VIEW_MORTGAGE_COMPANY';
    case CreateMortgageCompany = 'CREATE_MORTGAGE_COMPANY';
    case UpdateMortgageCompany = 'UPDATE_MORTGAGE_COMPANY';
    case DeleteMortgageCompany = 'DELETE_MORTGAGE_COMPANY';
    case RestoreMortgageCompany = 'RESTORE_MORTGAGE_COMPANY';
    case BulkDeleteMortgageCompany = 'BULK_DELETE_MORTGAGE_COMPANY';
    case BulkRestoreMortgageCompany = 'BULK_RESTORE_MORTGAGE_COMPANY';

    case ViewAnyProduct = 'VIEW_ANY_PRODUCT';
    case ViewProduct = 'VIEW_PRODUCT';
    case CreateProduct = 'CREATE_PRODUCT';
    case UpdateProduct = 'UPDATE_PRODUCT';
    case DeleteProduct = 'DELETE_PRODUCT';
    case RestoreProduct = 'RESTORE_PRODUCT';
    case BulkDeleteProduct = 'BULK_DELETE_PRODUCT';
    case BulkRestoreProduct = 'BULK_RESTORE_PRODUCT';

    case ViewAnyZone = 'VIEW_ANY_ZONE';
    case ViewZone = 'VIEW_ZONE';
    case CreateZone = 'CREATE_ZONE';
    case UpdateZone = 'UPDATE_ZONE';
    case DeleteZone = 'DELETE_ZONE';
    case RestoreZone = 'RESTORE_ZONE';
    case BulkDeleteZone = 'BULK_DELETE_ZONE';
    case BulkRestoreZone = 'BULK_RESTORE_ZONE';

    case ViewAnyClaimStatus = 'VIEW_ANY_CLAIM_STATU';
    case ViewClaimStatus = 'VIEW_CLAIM_STATU';
    case CreateClaimStatus = 'CREATE_CLAIM_STATU';
    case UpdateClaimStatus = 'UPDATE_CLAIM_STATU';
    case DeleteClaimStatus = 'DELETE_CLAIM_STATU';
    case RestoreClaimStatus = 'RESTORE_CLAIM_STATU';
    case BulkDeleteClaimStatus = 'BULK_DELETE_CLAIM_STATU';
    case BulkRestoreClaimStatus = 'BULK_RESTORE_CLAIM_STATU';

    case ViewAnyEmailData = 'VIEW_ANY_EMAIL_DATA';
    case ViewEmailData = 'VIEW_EMAIL_DATA';
    case CreateEmailData = 'CREATE_EMAIL_DATA';
    case UpdateEmailData = 'UPDATE_EMAIL_DATA';
    case DeleteEmailData = 'DELETE_EMAIL_DATA';
    case RestoreEmailData = 'RESTORE_EMAIL_DATA';
    case BulkDeleteEmailData = 'BULK_DELETE_EMAIL_DATA';
    case BulkRestoreEmailData = 'BULK_RESTORE_EMAIL_DATA';

    case ViewAnyCategoryProduct = 'VIEW_ANY_CATEGORY_PRODUCT';
    case ViewCategoryProduct = 'VIEW_CATEGORY_PRODUCT';
    case CreateCategoryProduct = 'CREATE_CATEGORY_PRODUCT';
    case UpdateCategoryProduct = 'UPDATE_CATEGORY_PRODUCT';
    case DeleteCategoryProduct = 'DELETE_CATEGORY_PRODUCT';
    case RestoreCategoryProduct = 'RESTORE_CATEGORY_PRODUCT';
    case BulkDeleteCategoryProduct = 'BULK_DELETE_CATEGORY_PRODUCT';
    case BulkRestoreCategoryProduct = 'BULK_RESTORE_CATEGORY_PRODUCT';

    case ViewAnyProjectType = 'VIEW_ANY_PROJECT_TYPE';
    case ViewProjectType = 'VIEW_PROJECT_TYPE';
    case CreateProjectType = 'CREATE_PROJECT_TYPE';
    case UpdateProjectType = 'UPDATE_PROJECT_TYPE';
    case DeleteProjectType = 'DELETE_PROJECT_TYPE';
    case RestoreProjectType = 'RESTORE_PROJECT_TYPE';
    case BulkDeleteProjectType = 'BULK_DELETE_PROJECT_TYPE';
    case BulkRestoreProjectType = 'BULK_RESTORE_PROJECT_TYPE';

    case ViewAnyPortfolio = 'VIEW_ANY_PORTFOLIO';
    case ViewPortfolio = 'VIEW_PORTFOLIO';
    case CreatePortfolio = 'CREATE_PORTFOLIO';
    case UpdatePortfolio = 'UPDATE_PORTFOLIO';
    case DeletePortfolio = 'DELETE_PORTFOLIO';
    case RestorePortfolio = 'RESTORE_PORTFOLIO';
    case BulkDeletePortfolio = 'BULK_DELETE_PORTFOLIO';
    case BulkRestorePortfolio = 'BULK_RESTORE_PORTFOLIO';

    case ViewAnyDocumentTemplate = 'VIEW_ANY_DOCUMENT_TEMPLATE';
    case ViewDocumentTemplate = 'VIEW_DOCUMENT_TEMPLATE';
    case CreateDocumentTemplate = 'CREATE_DOCUMENT_TEMPLATE';
    case UpdateDocumentTemplate = 'UPDATE_DOCUMENT_TEMPLATE';
    case DeleteDocumentTemplate = 'DELETE_DOCUMENT_TEMPLATE';
    case RestoreDocumentTemplate = 'RESTORE_DOCUMENT_TEMPLATE';
    case BulkDeleteDocumentTemplate = 'BULK_DELETE_DOCUMENT_TEMPLATE';
    case BulkRestoreDocumentTemplate = 'BULK_RESTORE_DOCUMENT_TEMPLATE';
    case ExportDocumentTemplate = 'EXPORT_DOCUMENT_TEMPLATE';

    case ViewAnyDocumentTemplateAlliance = 'VIEW_ANY_DOCUMENT_TEMPLATE_ALLIANCE';
    case ViewDocumentTemplateAlliance = 'VIEW_DOCUMENT_TEMPLATE_ALLIANCE';
    case CreateDocumentTemplateAlliance = 'CREATE_DOCUMENT_TEMPLATE_ALLIANCE';
    case UpdateDocumentTemplateAlliance = 'UPDATE_DOCUMENT_TEMPLATE_ALLIANCE';
    case DeleteDocumentTemplateAlliance = 'DELETE_DOCUMENT_TEMPLATE_ALLIANCE';
    case RestoreDocumentTemplateAlliance = 'RESTORE_DOCUMENT_TEMPLATE_ALLIANCE';
    case BulkDeleteDocumentTemplateAlliance = 'BULK_DELETE_DOCUMENT_TEMPLATE_ALLIANCE';
    case BulkRestoreDocumentTemplateAlliance = 'BULK_RESTORE_DOCUMENT_TEMPLATE_ALLIANCE';
    case ExportDocumentTemplateAlliance = 'EXPORT_DOCUMENT_TEMPLATE_ALLIANCE';

    case ViewAnyDocumentTemplateAdjuster = 'VIEW_ANY_DOCUMENT_TEMPLATE_ADJUSTER';
    case ViewDocumentTemplateAdjuster = 'VIEW_DOCUMENT_TEMPLATE_ADJUSTER';
    case CreateDocumentTemplateAdjuster = 'CREATE_DOCUMENT_TEMPLATE_ADJUSTER';
    case UpdateDocumentTemplateAdjuster = 'UPDATE_DOCUMENT_TEMPLATE_ADJUSTER';
    case DeleteDocumentTemplateAdjuster = 'DELETE_DOCUMENT_TEMPLATE_ADJUSTER';
    case RestoreDocumentTemplateAdjuster = 'RESTORE_DOCUMENT_TEMPLATE_ADJUSTER';
    case BulkDeleteDocumentTemplateAdjuster = 'BULK_DELETE_DOCUMENT_TEMPLATE_ADJUSTER';
    case BulkRestoreDocumentTemplateAdjuster = 'BULK_RESTORE_DOCUMENT_TEMPLATE_ADJUSTER';
    case ExportDocumentTemplateAdjuster = 'EXPORT_DOCUMENT_TEMPLATE_ADJUSTER';

    case ViewAnyEsxFile = 'VIEW_ANY_ESX_FILE';
    case ViewEsxFile = 'VIEW_ESX_FILE';
    case CreateEsxFile = 'CREATE_ESX_FILE';
    case UpdateEsxFile = 'UPDATE_ESX_FILE';
    case DeleteEsxFile = 'DELETE_ESX_FILE';
    case RestoreEsxFile = 'RESTORE_ESX_FILE';
    case BulkDeleteEsxFile = 'BULK_DELETE_ESX_FILE';
    case BulkRestoreEsxFile = 'BULK_RESTORE_ESX_FILE';
    case ExportEsxFile = 'EXPORT_ESX_FILE';
    case AssignEsxFile = 'ASSIGN_ESX_FILE';
    case ManageAllEsxFile = 'MANAGE_ALL_ESX_FILE';

    case ViewAnyTaxDocument = 'VIEW_ANY_TAX_DOCUMENT';
    case ViewTaxDocument = 'VIEW_TAX_DOCUMENT';
    case CreateTaxDocument = 'CREATE_TAX_DOCUMENT';
    case UpdateTaxDocument = 'UPDATE_TAX_DOCUMENT';
    case DeleteTaxDocument = 'DELETE_TAX_DOCUMENT';
    case DownloadTaxDocument = 'DOWNLOAD_TAX_DOCUMENT';
    case ViewTaxIdTaxDocument = 'VIEW_TAX_ID_TAX_DOCUMENT';
    case SignTaxDocument = 'SIGN_TAX_DOCUMENT';

    case ViewAnyCustomer = 'VIEW_ANY_CUSTOMER';
    case ViewCustomer = 'VIEW_CUSTOMER';
    case CreateCustomer = 'CREATE_CUSTOMER';
    case UpdateCustomer = 'UPDATE_CUSTOMER';
    case DeleteCustomer = 'DELETE_CUSTOMER';
    case RestoreCustomer = 'RESTORE_CUSTOMER';
    case BulkDeleteCustomer = 'BULK_DELETE_CUSTOMER';
    case BulkRestoreCustomer = 'BULK_RESTORE_CUSTOMER';
    case ExportCustomer = 'EXPORT_CUSTOMER';

    case ViewAnyProperty = 'VIEW_ANY_PROPERTY';
    case ViewProperty = 'VIEW_PROPERTY';
    case CreateProperty = 'CREATE_PROPERTY';
    case UpdateProperty = 'UPDATE_PROPERTY';
    case DeleteProperty = 'DELETE_PROPERTY';
    case RestoreProperty = 'RESTORE_PROPERTY';
    case BulkDeleteProperty = 'BULK_DELETE_PROPERTY';
    case BulkRestoreProperty = 'BULK_RESTORE_PROPERTY';
    case ExportProperty = 'EXPORT_PROPERTY';

    // The estimates of a claim. Which claim is reached is the claim's rule.
    case ViewAnyEstimate = 'VIEW_ANY_ESTIMATE';
    case ViewEstimate = 'VIEW_ESTIMATE';
    case CreateEstimate = 'CREATE_ESTIMATE';
    case UpdateEstimate = 'UPDATE_ESTIMATE';
    case DeleteEstimate = 'DELETE_ESTIMATE';
    case RestoreEstimate = 'RESTORE_ESTIMATE';
    case BulkDeleteEstimate = 'BULK_DELETE_ESTIMATE';
    case BulkRestoreEstimate = 'BULK_RESTORE_ESTIMATE';
    case ExportEstimate = 'EXPORT_ESTIMATE';
    // Approving or rejecting is apart from writing: the author does not sign off.
    case ApproveEstimate = 'APPROVE_ESTIMATE';
    // The invoices of a claim. Which claim is reached is the claim's rule.
    case ViewAnyInvoice = 'VIEW_ANY_INVOICE';
    case ViewInvoice = 'VIEW_INVOICE';
    case CreateInvoice = 'CREATE_INVOICE';
    case UpdateInvoice = 'UPDATE_INVOICE';
    case DeleteInvoice = 'DELETE_INVOICE';
    case RestoreInvoice = 'RESTORE_INVOICE';
    case BulkDeleteInvoice = 'BULK_DELETE_INVOICE';
    case BulkRestoreInvoice = 'BULK_RESTORE_INVOICE';
    case ExportInvoice = 'EXPORT_INVOICE';
    // The scope sheet of a claim. Which claim is reached is the claim's rule.
    case ViewScopeSheet = 'VIEW_SCOPE_SHEET';
    case CreateScopeSheet = 'CREATE_SCOPE_SHEET';
    case UpdateScopeSheet = 'UPDATE_SCOPE_SHEET';
    case DeleteScopeSheet = 'DELETE_SCOPE_SHEET';

    case ViewAnyClaim = 'VIEW_ANY_CLAIM';
    case ViewClaim = 'VIEW_CLAIM';
    case CreateClaim = 'CREATE_CLAIM';
    case UpdateClaim = 'UPDATE_CLAIM';
    case DeleteClaim = 'DELETE_CLAIM';
    case RestoreClaim = 'RESTORE_CLAIM';
    case BulkDeleteClaim = 'BULK_DELETE_CLAIM';
    case BulkRestoreClaim = 'BULK_RESTORE_CLAIM';
    case ExportClaim = 'EXPORT_CLAIM';
    case ManageAllClaim = 'MANAGE_ALL_CLAIM';

    /**
     * @return list<string>
     */
    public static function userValues(): array
    {
        return array_map(
            static fn (self $permission): string => $permission->value,
            self::cases(),
        );
    }
}

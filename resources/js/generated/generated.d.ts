declare namespace App {
    namespace Data {
        export type SavedViewData = {
            readonly uuid: string;
            readonly resource: string;
            readonly name: string;
            readonly search: string | null;
            readonly sort_field: string | null;
            readonly sort_order: number;
            readonly per_page: number;
            readonly filters: Record<string, string | string[]>;
        };
        namespace Auth {
            export type AuthTokenData = {
                readonly token: string;
                readonly token_type: string;
                readonly expires_at: string;
                readonly user: App.Data.Auth.UserData;
            };
            export type IdleSessionData = {
                readonly warnAfterSeconds: number;
                readonly graceSeconds: number;
                readonly keepAliveEndpoint: string;
                readonly logoutEndpoint: string;
            };
            export type PasskeyData = {
                readonly id: number;
                readonly name: string;
                readonly authenticator: string | null;
                readonly created_at: string | null;
                readonly last_used_at: string | null;
            };
            export type ProfilePhotoData = {
                readonly profile_photo_url: string | null;
            };
            export type UserData = {
                readonly uuid: string;
                readonly first_name: string;
                readonly last_name: string | null;
                readonly name: string;
                readonly username: string | null;
                readonly email: string;
                readonly email_verified: boolean;
                readonly phone: string | null;
                readonly date_of_birth: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly gender: string | null;
                readonly profile_photo_url: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly terms_and_conditions: boolean;
                readonly two_factor_enabled: boolean;
                readonly permissions: string[];
            };
        }
    }
    namespace Enums {
        export type SecurityEvent =
            | 'password.changed'
            | '2fa.enabled'
            | '2fa.disabled'
            | '2fa.recovery_codes_regenerated'
            | 'auth.account_locked'
            | 'email.changed'
            | 'passkey.registered'
            | 'passkey.deleted'
            | 'auth.factors_revoked';
    }
}
declare namespace Illuminate {
    export type CursorPaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            path: string;
            per_page: number;
            next_cursor: string | null;
            next_page_url: string | null;
            prev_cursor: string | null;
            prev_page_url: string | null;
        };
    };
    export type CursorPaginatorInterface<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
    export type LengthAwarePaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            total: number;
            current_page: number;
            first_page_url: string;
            from: number | null;
            last_page: number;
            last_page_url: string;
            next_page_url: string | null;
            path: string;
            per_page: number;
            prev_page_url: string | null;
            to: number | null;
        };
    };
    export type LengthAwarePaginatorInterface<TKey, TValue> = Illuminate.LengthAwarePaginator<
        TKey,
        TValue
    >;
}
declare namespace Modules {
    namespace AccessControl {
        namespace Data {
            export type FilterOptionsData = {
                readonly permissions: string[];
                readonly roles: string[];
                readonly groups: string[];
            };
            export type PermissionCatalogData = {
                readonly permissions: Modules.AccessControl.Data.PermissionOptionData[];
            };
            export type PermissionData = {
                readonly uuid: string;
                readonly name: string;
                readonly guard_name: string;
                readonly group: string;
                readonly is_system: boolean;
                readonly roles_count: number;
                readonly users_count: number;
                readonly created_at: string | null;
                readonly updated_at: string | null;
            };
            export type PermissionFilterData = {
                readonly search: string | null;
                readonly type: string | null;
                readonly group: string | null;
                readonly role: string | null;
                readonly date_from: string | null;
                readonly date_to: string | null;
                readonly sort_field: string;
                readonly sort_order: number;
                readonly page: number;
                readonly per_page: number;
            };
            export type PermissionInputData = {
                readonly name: string;
            };
            export type PermissionOptionData = {
                readonly name: string;
                readonly group: string;
                readonly is_system: boolean;
            };
            export type RoleData = {
                readonly uuid: string;
                readonly name: string;
                readonly guard_name: string;
                readonly is_system: boolean;
                readonly permissions_count: number;
                readonly users_count: number;
                readonly created_at: string | null;
                readonly updated_at: string | null;
            };
            export type RoleDetailData = {
                readonly uuid: string;
                readonly name: string;
                readonly guard_name: string;
                readonly is_system: boolean;
                readonly permissions: string[];
                readonly users_count: number;
                readonly created_at: string | null;
                readonly updated_at: string | null;
            };
            export type RoleFilterData = {
                readonly search: string | null;
                readonly type: string | null;
                readonly permission: string | null;
                readonly date_from: string | null;
                readonly date_to: string | null;
                readonly sort_field: string;
                readonly sort_order: number;
                readonly page: number;
                readonly per_page: number;
            };
            export type RoleInputData = {
                readonly name: string;
                readonly permissions: string[];
            };
        }
    }
    namespace ActivityLog {
        namespace Data {
            export type ActivityEntryData = {
                readonly uuid: string;
                readonly log_name: string;
                readonly event: string;
                readonly description: string;
                readonly causer_name: string | null;
                readonly subject_type: string | null;
                readonly properties: Record<string, string | number | string[]>;
                readonly created_at: string;
            };
            export type ActivityFilterData = {
                readonly search: string | null;
                readonly log_name: string | null;
                readonly event: string | null;
                readonly subject_type: string | null;
                readonly subject_id: string | null;
                readonly date_from: string | null;
                readonly date_to: string | null;
                readonly timezone: string | null;
                readonly sort_field: string;
                readonly sort_order: number;
                readonly page: number;
                readonly per_page: number;
            };
        }
    }
    namespace AllianceCompanies {
        namespace Data {
            export type AllianceCompanyCollectionData = {
                data: Modules.AllianceCompanies.Data.AllianceCompanyData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type AllianceCompanyData = {
                uuid: string;
                alliance_company_name: string;
                address: string | null;
                phone: string | null;
                email: string | null;
                website: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type AllianceCompanyDetailData = {
                data: Modules.AllianceCompanies.Data.AllianceCompanyData;
            };
            export type AllianceCompanyFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Backups {
        namespace Data {
            export type BackupActivityData = {
                readonly uuid: string;
                readonly event: string;
                readonly description: string;
                readonly causer_name: string | null;
                readonly properties: Record<string, string | number>;
                readonly created_at: string;
            };
            export type BackupArchiveData = {
                readonly uuid: string;
                readonly disk: string;
                readonly filename: string;
                readonly size_bytes: number;
                readonly size_human: string;
                readonly taken_at: string;
                readonly age_days: number;
                readonly is_newest: boolean;
                readonly is_trashed: boolean;
            };
            export type BackupDetailData = {
                readonly backup: Modules.Backups.Data.BackupArchiveData;
                readonly activities: Modules.Backups.Data.BackupActivityData[];
            };
            export type BackupFilterData = {
                readonly search: string | null;
                readonly status: string;
                readonly disk: string | null;
                readonly date_from: string | null;
                readonly date_to: string | null;
                readonly sort_field: string;
                readonly sort_order: number;
                readonly page: number;
                readonly per_page: number;
            };
            export type BackupListData = {
                readonly rows: Modules.Backups.Data.BackupArchiveData[];
                readonly total: number;
                readonly page: number;
                readonly per_page: number;
                readonly last_page: number;
            };
            export type BackupRunStatusData = {
                readonly status: Modules.Backups.Domain.Enums.BackupRunStatus;
                readonly updated_at: string | null;
            };
        }
        namespace Domain {
            namespace Enums {
                export type BackupRunStatus =
                    'idle' | 'queued' | 'running' | 'succeeded' | 'failed' | 'skipped';
            }
        }
    }
    namespace Blog {
        namespace Data {
            export type BlogCategoryBulkResultData = {
                affected: number;
            };
            export type BlogCategoryCollectionData = {
                data: Modules.Blog.Data.BlogCategoryData[];
                current_page: number;
                last_page: number;
                per_page: number;
                from: number | null;
                to: number | null;
                total: number;
            };
            export type BlogCategoryData = {
                uuid: string;
                blog_category_name: string;
                blog_category_slug: string;
                blog_category_description: string | null;
                blog_category_image: string | null;
                image_url: string | null;
                status: string;
                posts_count: number;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type BlogCategoryDetailData = {
                data: Modules.Blog.Data.BlogCategoryData;
            };
            export type BlogCategoryFilterData = {
                search: string | null;
                status: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type PublicBlogCategoryCollectionData = {
                data: Modules.Blog.Data.PublicBlogCategoryData[];
                current_page: number;
                last_page: number;
                per_page: number;
                from: number | null;
                to: number | null;
                total: number;
            };
            export type PublicBlogCategoryData = {
                uuid: string;
                blog_category_name: string;
                blog_category_slug: string;
                blog_category_description: string | null;
                image_url: string | null;
            };
            export type PublicBlogCategoryDetailData = {
                data: Modules.Blog.Data.PublicBlogCategoryData;
            };
            export type PublicBlogCategoryFilterData = {
                page: number;
                perPage: number;
            };
        }
    }
    namespace Campaigns {
        namespace Data {
            export type CampaignDraftData = {
                headline: string;
                primary_text: string;
                description: string | null;
                call_to_action: string;
                hashtags: string[];
                lead_form_questions: string[];
                targeting_suggestions: string[];
                platforms: Record<string, Modules.Campaigns.Data.PlatformCampaignContentData>;
                cover_image_concept: Modules.Campaigns.Data.CampaignImageConceptData;
                research_sources: {
                    source: string;
                    relevance: string;
                    key_insight: string;
                    used_in: string[];
                }[];
                tavily_data_used: string[];
                provider: string;
                cover_image_path: string | null;
                cover_image_url: string | null;
                cover_image_prompt: string | null;
            };
            export type CampaignEvaluationData = {
                scores: Modules.Campaigns.Data.CampaignScoreSetData;
                explanations: Record<string, string>;
                optimization_suggestions: string[];
                ai_detection_risk: {
                    value: number;
                    label: string;
                    explanation: string;
                };
                evaluator_provider: string;
            };
            export type CampaignFilterData = {
                search: string | null;
                status: string | null;
                date_from: string | null;
                date_to: string | null;
            };
            export type CampaignImageConceptData = {
                title: string;
                visual: string;
            };
            export type CampaignSceneData = {
                duration: number;
                voiceover: string;
                visualDescription: string;
                imagePrompt: string;
                videoPrompt: string;
                onScreenText: string | null;
                transition: string | null;
            };
            export type CampaignScoreResultData = {
                value: number;
                threshold: number;
                passes: boolean;
                factors: Record<string, number>;
                explanation: string;
            };
            export type CampaignScoreSetData = {
                audience_fit_score: Modules.Campaigns.Data.CampaignScoreResultData;
                virality_score: Modules.Campaigns.Data.CampaignScoreResultData;
                roi_potential_score: Modules.Campaigns.Data.CampaignScoreResultData;
                lead_quality_score: Modules.Campaigns.Data.CampaignScoreResultData;
                trend_relevance_score: Modules.Campaigns.Data.CampaignScoreResultData;
                all_scores_pass: boolean;
                overall_average: number;
                success_probability_label: string;
            };
            export type CampaignTopicIdeaData = {
                title: string;
                angle: string;
                hook: string;
                platform: string;
                estimated_virality: number;
                estimated_engagement: string;
                estimated_roi: number;
                estimated_lead_potential: number;
                difficulty: string;
                why_it_works: string;
                key_trend: string;
                suggested_format: string;
                content_type: string;
                funnel_stage: string;
            };
            export type CampaignVideoPackageData = {
                scenes: Modules.Campaigns.Data.CampaignVideoSceneData[];
                clean_script: string;
                sound_suggestion: string;
                target_duration_seconds: number;
                creative_style: string;
                voiceover_audio_path: string | null;
                voiceover_audio_url: string | null;
            };
            export type CampaignVideoSceneData = {
                scene_number: number;
                start_time: number;
                end_time: number;
                duration: number;
                voiceover: string;
                visual_description: string;
                image_prompt: string;
                video_prompt: string;
                on_screen_text: string;
                transition: string;
            };
            export type GenerateCampaignData = {
                topic: string;
                provider: string;
                language: string;
                businessGoal: string;
                brandVoice: string;
                funnelStage: string;
                platform: string;
                adFormat: string;
                angle: string | null;
                hook: string | null;
                keyTrend: string | null;
                niche: string | null;
                audience: string | null;
                generateImages: boolean;
                city: string | null;
                state: string | null;
                country: string | null;
                location: string | null;
                brief: string | null;
                service: string | null;
                offer: string | null;
                additionalInstructions: string | null;
                aspectRatio: string;
                targetDuration: number;
                voiceId: string | null;
            };
            export type GeneratedCampaignData = {
                headline: string;
                primary_text: string;
                description: string | null;
                call_to_action: string;
                hashtags: string[];
                lead_form_questions: string[];
                targeting_suggestions: string[];
                platforms: Record<string, Modules.Campaigns.Data.PlatformCampaignContentData>;
                scenes: Modules.Campaigns.Data.CampaignVideoSceneData[];
                cover_image_path: string | null;
                cover_image_url: string | null;
                cover_image_prompt: string | null;
                scores: Modules.Campaigns.Data.CampaignScoreSetData;
                optimization_suggestions: string[];
                research_sources: {
                    source: string;
                    relevance: string;
                    key_insight: string;
                    used_in: string[];
                }[];
                tavily_data_used: string[];
                ai_detection_risk: {
                    value: number;
                    label: string;
                    explanation: string;
                };
                provider: string;
                evaluator_provider: string;
                iterations_required: number;
                quality_warning: boolean;
                quality_warning_message: string | null;
            };
            export type PlatformCampaignContentData = {
                platform: string;
                adapted_primary_text: string;
                character_count: number;
                headline: string;
                description: string | null;
                hashtags: string[];
                image_concept: Modules.Campaigns.Data.CampaignImageConceptData;
                video_package: Modules.Campaigns.Data.CampaignVideoPackageData | null;
                image_prompt: string | null;
                image_path: string | null;
                image_url: string | null;
            };
            export type SuggestCampaignTopicsData = {
                provider: string;
                language: string;
                niche: string | null;
                audience: string | null;
                businessGoal: string | null;
                city: string | null;
                state: string | null;
                country: string | null;
                location: string | null;
            };
            export type UpdateCampaignData = {
                headline: string;
                primaryText: string;
                description: string | null;
                callToAction: string;
                hashtags: string[];
                leadFormQuestions: string[];
                status: string;
                scheduledAt: string | null;
            };
            export type VideoEstimateData = {
                scene_count: number;
                total_seconds: number;
                estimated_cost_minor: number;
                model: string;
                resolution: string;
                hash: string;
            };
        }
        namespace Domain {
            namespace Enums {
                export type CampaignAdFormat = 'feed' | 'story' | 'reel' | 'carousel' | 'lead_form';
                export type CampaignAssetStatus = 'pending' | 'generating' | 'ready' | 'failed';
                export type CampaignAssetType =
                    'image' | 'voiceover' | 'video' | 'thumbnail' | 'final_video' | 'subtitles';
                export type CampaignBrandVoice =
                    'professional' | 'conversational' | 'trendy' | 'inspirational' | 'humorous';
                export type CampaignBusinessGoal =
                    'awareness' | 'engagement' | 'leads' | 'sales' | 'retention';
                export type CampaignFunnelStage = 'tofu' | 'mofu' | 'bofu' | 'loyalty';
                export type CampaignLanguage = 'es' | 'en' | 'pt-PT';
                export type CampaignPlatform = 'facebook' | 'instagram' | 'both';
                export type CampaignSceneStatus =
                    | 'pending'
                    | 'image_ready'
                    | 'voiceover_ready'
                    | 'video_generating'
                    | 'video_ready'
                    | 'failed';
                export type CampaignStatus =
                    | 'draft'
                    | 'script_generating'
                    | 'script_review'
                    | 'script_approved'
                    | 'assets_generating'
                    | 'assets_review'
                    | 'video_generation_pending'
                    | 'video_generating'
                    | 'assembly_pending'
                    | 'assembling'
                    | 'completed'
                    | 'failed'
                    | 'published'
                    | 'scheduled';
            }
        }
    }
    namespace CauseOfLosses {
        namespace Data {
            export type CauseOfLossCollectionData = {
                data: Modules.CauseOfLosses.Data.CauseOfLossData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type CauseOfLossData = {
                uuid: string;
                cause_loss_name: string;
                description: string | null;
                severity: Shared.Domain.Enums.Severity;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type CauseOfLossDetailData = {
                data: Modules.CauseOfLosses.Data.CauseOfLossData;
            };
            export type CauseOfLossFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace ClaimStatuses {
        namespace Data {
            export type ClaimStatusCollectionData = {
                data: Modules.ClaimStatuses.Data.ClaimStatusData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ClaimStatusData = {
                uuid: string;
                claim_status_name: string;
                background_color: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ClaimStatusDetailData = {
                data: Modules.ClaimStatuses.Data.ClaimStatusData;
            };
            export type ClaimStatusFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Claims {
        namespace Data {
            export type ClaimAllianceData = {
                alliance_company: Shared.Application.DTOs.SelectOptionData;
                assignment_date: string;
            };
            export type ClaimCollectionData = {
                data: Modules.Claims.Data.ClaimData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ClaimData = {
                uuid: string;
                claim_internal_id: string;
                claim_number: string | null;
                policy_number: string;
                date_of_loss: string | null;
                claim_status: Shared.Application.DTOs.SelectOptionData;
                claim_status_color: string | null;
                type_damage: Shared.Application.DTOs.SelectOptionData;
                customer: Shared.Application.DTOs.SelectOptionData | null;
                property: Shared.Application.DTOs.SelectOptionData;
                insurance_company: Shared.Application.DTOs.SelectOptionData | null;
                referred_by: Shared.Application.DTOs.SelectOptionData;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ClaimDetailData = {
                summary: Modules.Claims.Data.ClaimData;
                customer_email: string | null;
                customer_cell_phone: string | null;
                public_company: Shared.Application.DTOs.SelectOptionData | null;
                mortgage_company: Shared.Application.DTOs.SelectOptionData | null;
                description_of_loss: string | null;
                damage_description: string | null;
                scope_of_work: string | null;
                number_of_floors: number | null;
                claim_date: string | null;
                work_date: string | null;
                customer_reviewed: boolean | null;
                causes_of_loss: Shared.Application.DTOs.SelectOptionData[];
                alliances: Modules.Claims.Data.ClaimAllianceData[];
                public_adjuster: Modules.Claims.Data.ClaimPublicAdjusterData | null;
                agreement_ready: boolean;
                signers: Modules.Claims.Data.ClaimSignerData[];
            };
            export type ClaimDocumentLinkData = {
                url: string;
                expires_at: string;
            };
            export type ClaimFilterData = {
                claimStatus: string | null;
                typeDamage: string | null;
                insuranceCompany: string | null;
                dateOfLossFrom: string | null;
                dateOfLossTo: string | null;
                createdFrom: string | null;
                createdTo: string | null;
                timezone: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type ClaimPublicAdjusterData = {
                uuid: string;
                name: string;
                assigned_at: string | null;
                document_ready: boolean;
            };
            export type ClaimSignerData = {
                customer_uuid: string;
                name: string;
                role: string | null;
                is_claimant: boolean;
            };
        }
    }
    namespace CompanyData {
        namespace Data {
            export type CompanyAssetsDto = {
                readonly logo_url: string | null;
                readonly logo_white_url: string | null;
                readonly mark_url: string | null;
                readonly signature_url: string | null;
            };
            export type CompanyBrandingDto = {
                readonly name: string;
                readonly description: string | null;
                readonly url: string | null;
                readonly logo_url: string;
                readonly logo_white_url: string;
                readonly mark_url: string;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly country_code: string | null;
                readonly phone: string | null;
                readonly support_email: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly socials: Modules.CompanyData.Data.CompanySocialsDto;
            };
            export type CompanyDataDto = {
                readonly uuid: string;
                readonly name: string | null;
                readonly company_name: string;
                readonly email: string | null;
                readonly description: string | null;
                readonly phone: string | null;
                readonly nif_nipc: string | null;
                readonly nie: string | null;
                readonly bank_beneficiary: string | null;
                readonly bank_iban: string | null;
                readonly bank_bic: string | null;
                readonly bank_name: string | null;
                readonly invoice_notes: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly country_code: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly website: string | null;
                readonly facebook_link: string | null;
                readonly instagram_link: string | null;
                readonly linkedin_link: string | null;
                readonly twitter_link: string | null;
                readonly tiktok_link: string | null;
                readonly updated_at: string | null;
                readonly logo_path: string | null;
                readonly logo_white_path: string | null;
                readonly mark_path: string | null;
            };
            export type CompanySocialsDto = {
                readonly linkedin: string | null;
                readonly twitter: string | null;
                readonly instagram: string | null;
                readonly facebook: string | null;
                readonly tiktok: string | null;
            };
            export type SaveCompanyDataData = {
                readonly name: string;
                readonly company_name: string;
                readonly email: string;
                readonly description: string | null;
                readonly phone: string | null;
                readonly nif_nipc: string | null;
                readonly nie: string | null;
                readonly bank_beneficiary: string | null;
                readonly bank_iban: string | null;
                readonly bank_bic: string | null;
                readonly bank_name: string | null;
                readonly invoice_notes: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly country_code: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly website: string | null;
                readonly facebook_link: string | null;
                readonly instagram_link: string | null;
                readonly linkedin_link: string | null;
                readonly twitter_link: string | null;
                readonly tiktok_link: string | null;
                readonly updated_at: string | null;
            };
        }
        namespace Enums {
            export type CompanyAsset = 'logo' | 'logo_white' | 'mark' | 'signature';
        }
    }
    namespace ContactSupport {
        namespace Data {
            export type ContactSupportCollectionData = {
                data: Modules.ContactSupport.Data.ContactSupportData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ContactSupportData = {
                uuid: string;
                full_name: string;
                email: string;
                subject: string;
                is_read: boolean;
                created_at: string | null;
                deleted_at: string | null;
            };
            export type ContactSupportDetailData = {
                uuid: string;
                full_name: string;
                email: string;
                phone: string;
                subject: string;
                message: string;
                is_read: boolean;
                sms_consent: boolean;
                sms_consent_at: string | null;
                sms_consent_source: string | null;
                consent_text_version: string | null;
                created_at: string | null;
                deleted_at: string | null;
            };
            export type ContactSupportFilterData = {
                search: string | null;
                status: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type ContactSupportPreviewData = {
                uuid: string;
                full_name: string;
                subject: string;
                created_at: string | null;
            };
            export type ContactSupportReceiptData = {
                readonly reference: string;
                readonly status: string;
            };
            export type ContactSupportUnreadData = {
                count: number;
                latest: Modules.ContactSupport.Data.ContactSupportPreviewData[];
            };
            export type HoneypotData = {
                readonly enabled: boolean;
                readonly name_field_name: string;
                readonly unrandomized_name_field_name: string;
                readonly valid_from_field_name: string;
                readonly encrypted_valid_from: string;
                readonly with_csp: boolean;
            };
        }
    }
    namespace Customers {
        namespace Data {
            export type CustomerCollectionData = {
                data: Modules.Customers.Data.CustomerData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type CustomerData = {
                uuid: string;
                first_name: string;
                last_name: string | null;
                full_name: string;
                email: string;
                cell_phone: string | null;
                home_phone: string | null;
                occupation: string | null;
                properties_count: number | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type CustomerDetailData = {
                data: Modules.Customers.Data.CustomerData;
                properties: Modules.Customers.Data.CustomerPropertyData[];
            };
            export type CustomerFilterData = {
                createdFrom: string | null;
                createdTo: string | null;
                timezone: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type CustomerPropertyData = {
                property_uuid: string;
                address: string;
                address2: string | null;
                city: string | null;
                state: string | null;
                zip_code: string | null;
                role: string;
                role_label: string;
            };
            export type PropertyCollectionData = {
                data: Modules.Customers.Data.PropertyData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type PropertyCustomerData = {
                customer_uuid: string;
                full_name: string;
                role: string;
                role_label: string;
            };
            export type PropertyData = {
                uuid: string;
                address: string;
                address2: string | null;
                city: string | null;
                state: string | null;
                zip_code: string | null;
                country: string;
                latitude: string | null;
                longitude: string | null;
                customers_count: number | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type PropertyDetailData = {
                data: Modules.Customers.Data.PropertyData;
                customers: Modules.Customers.Data.PropertyCustomerData[];
            };
            export type PropertyFilterData = {
                state: string | null;
                country: string | null;
                customer: string | null;
                createdFrom: string | null;
                createdTo: string | null;
                timezone: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
        namespace Enums {
            export type PropertyRole = 'owner' | 'co-owner' | 'additional-signer';
        }
    }
    namespace DocumentTemplates {
        namespace Data {
            export type DocumentTemplateCollectionData = {
                data: Modules.DocumentTemplates.Data.DocumentTemplateData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type DocumentTemplateData = {
                uuid: string;
                template_name: string;
                template_description: string | null;
                template_type: string;
                file_name: string;
                file_extension: string;
                uploaded_by_name: string | null;
                alliance_company: Shared.Application.DTOs.SelectOptionData | null;
                public_adjuster: Shared.Application.DTOs.SelectOptionData | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type DocumentTemplateDetailData = {
                data: Modules.DocumentTemplates.Data.DocumentTemplateData;
            };
            export type DocumentTemplateFilterData = {
                type: string | null;
                uploaded_by: string | null;
                alliance_company: string | null;
                date_from: string | null;
                date_to: string | null;
                public_adjuster: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type DocumentTemplateLinkData = {
                url: string;
                expires_at: string;
            };
        }
        namespace Enums {
            export type TemplateAbility =
                | 'VIEW_ANY'
                | 'VIEW'
                | 'CREATE'
                | 'UPDATE'
                | 'DELETE'
                | 'RESTORE'
                | 'BULK_DELETE'
                | 'BULK_RESTORE'
                | 'EXPORT';
            export type TemplateField =
                'template_name' | 'template_description' | 'template_type' | 'template_path';
            export type TemplateKind = 'general' | 'alliance' | 'adjuster';
        }
    }
    namespace EmailData {
        namespace Data {
            export type EmailDataCollectionData = {
                data: Modules.EmailData.Data.EmailDataData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type EmailDataData = {
                uuid: string;
                email: string;
                phone: string | null;
                type: string | null;
                description: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type EmailDataDetailData = {
                data: Modules.EmailData.Data.EmailDataData;
            };
            export type EmailDataFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Estimates {
        namespace Data {
            export type EstimateCollectionData = {
                data: Modules.Estimates.Data.EstimateData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type EstimateData = {
                uuid: string;
                number: string;
                type: string;
                status: string;
                parent_uuid: string | null;
                claim_uuid: string;
                claim_reference: string;
                claimant: string | null;
                property_address: string;
                total: string;
                net: string;
                created_by: string;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type EstimateDetailData = {
                summary: Modules.Estimates.Data.EstimateData;
                notes: string | null;
                scope_sheet_revision: number | null;
                overhead_percent: string;
                profit_percent: string;
                tax_percent: string;
                subtotal: string;
                overhead: string;
                profit: string;
                tax: string;
                total: string;
                depreciation: string;
                actual_cash_value: string;
                deductible: string;
                net: string;
                sent_at: string | null;
                decided_at: string | null;
                decided_by: string | null;
                items: Modules.Estimates.Data.EstimateItemData[];
            };
            export type EstimateFilterData = {
                status: string | null;
                type: string | null;
                claim: string | null;
                createdFrom: string | null;
                createdTo: string | null;
                timezone: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type EstimateItemData = {
                uuid: string;
                product_uuid: string | null;
                section: string | null;
                name: string;
                description: string | null;
                unit: string;
                quantity: string;
                unit_price: string;
                amount: string;
                depreciation: string;
                taxable: boolean;
            };
            export type EstimateProductOptionData = {
                uuid: string;
                name: string;
                unit: string | null;
                price: string | null;
                description: string | null;
            };
        }
        namespace Enums {
            export type EstimateStatus = 'draft' | 'sent' | 'approved' | 'rejected';
            export type EstimateType = 'mitigation' | 'reconstruction';
        }
    }
    namespace EsxFiles {
        namespace Data {
            export type EsxFileCollectionData = {
                data: Modules.EsxFiles.Data.EsxFileData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type EsxFileData = {
                uuid: string;
                file_name: string;
                file_size: number;
                uploader: Shared.Application.DTOs.SelectOptionData | null;
                assignees: Shared.Application.DTOs.SelectOptionData[] | null;
                can_manage: boolean;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type EsxFileDetailData = {
                data: Modules.EsxFiles.Data.EsxFileData;
            };
            export type EsxFileFilterData = {
                uploaded_by: string | null;
                public_adjuster: string | null;
                date_from: string | null;
                date_to: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type EsxFileLinkData = {
                url: string;
                expires_at: string;
            };
        }
    }
    namespace InsuranceCompanies {
        namespace Data {
            export type InsuranceCompanyCollectionData = {
                data: Modules.InsuranceCompanies.Data.InsuranceCompanyData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type InsuranceCompanyData = {
                uuid: string;
                insurance_company_name: string;
                address: string | null;
                phone: string | null;
                email: string | null;
                website: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type InsuranceCompanyDetailData = {
                data: Modules.InsuranceCompanies.Data.InsuranceCompanyData;
            };
            export type InsuranceCompanyFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Invoices {
        namespace Data {
            export type InvoiceCollectionData = {
                data: Modules.Invoices.Data.InvoiceData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type InvoiceData = {
                uuid: string;
                number: string;
                status: string;
                claim_uuid: string;
                claim_reference: string;
                bill_to_name: string;
                property_address: string;
                estimate_uuid: string;
                estimate_number: string;
                invoice_date: string;
                total: string;
                amount_paid: string;
                balance_due: string;
                created_by: string;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type InvoiceDetailData = {
                summary: Modules.Invoices.Data.InvoiceData;
                bill_to_address: string;
                bill_to_phone: string | null;
                bill_to_email: string | null;
                claim_number: string | null;
                policy_number: string | null;
                insurance_company: string | null;
                date_of_loss: string | null;
                type_of_loss: string | null;
                date_received: string | null;
                date_inspected: string | null;
                date_entered: string | null;
                price_list_code: string | null;
                notes: string | null;
                overhead_percent: string;
                profit_percent: string;
                tax_percent: string;
                subtotal: string;
                overhead: string;
                profit: string;
                tax: string;
                sent_at: string | null;
                paid_at: string | null;
                items: Modules.Invoices.Data.InvoiceItemData[];
            };
            export type InvoiceEstimateOptionData = {
                uuid: string;
                number: string;
                type: string;
                total: string;
            };
            export type InvoiceFilterData = {
                status: string | null;
                claim: string | null;
                dateFrom: string | null;
                dateTo: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type InvoiceItemData = {
                uuid: string;
                service_date: string | null;
                service_name: string;
                description: string | null;
                unit: string;
                quantity: string;
                rate: string;
                amount: string;
                taxable: boolean;
            };
            export type InvoiceSourceData = {
                claim_uuid: string;
                claim_reference: string;
                estimate_uuid: string;
                estimates: Modules.Invoices.Data.InvoiceEstimateOptionData[];
                bill_to_name: string;
                bill_to_address: string;
                bill_to_phone: string | null;
                bill_to_email: string | null;
                overhead_percent: string;
                profit_percent: string;
                tax_percent: string;
                items: Modules.Invoices.Data.InvoiceSourceLineData[];
            };
            export type InvoiceSourceLineData = {
                service_name: string;
                description: string | null;
                unit: string;
                quantity: string;
                rate: string;
                taxable: boolean;
            };
        }
        namespace Enums {
            export type InvoiceStatus = 'draft' | 'sent' | 'paid' | 'cancelled';
        }
    }
    namespace LeadAppointment {
        namespace Application {
            namespace Dtos {
                export type AppointmentData = {
                    uuid: string;
                    lead_uuid: string;
                    customer_name: string;
                    customer_email: string | null;
                    customer_phone: string | null;
                    address_line: string;
                    kind: string;
                    status: string;
                    is_emergency: boolean;
                    starts_at: string;
                    ends_at: string;
                    starts_at_local: string;
                    ends_at_local: string;
                    timezone: string;
                    region: string;
                    previous_starts_at: string | null;
                    google_event_id: string | null;
                    notes: string | null;
                    cancel_reason: string | null;
                    created_at: string | null;
                    deleted_at: string | null;
                };
                export type AppointmentFilterData = {
                    readonly appointment_status: string | null;
                    readonly record_state: string | null;
                    readonly kind: string | null;
                    readonly region: string | null;
                    readonly scheduled_only: string | null;
                    readonly sort_field: string;
                    readonly sort_order: number;
                    readonly page: number;
                    readonly per_page: number;
                    search: string | null;
                    status: string | null;
                    date_from: string | null;
                    date_to: string | null;
                };
                export type AssignableOwnerData = {
                    uuid: string;
                    name: string;
                };
                export type AvailabilityCalendarData = {
                    data: Modules.LeadAppointment.Application.Dtos.AvailabilityDayData[];
                };
                export type AvailabilityDayData = {
                    date: string;
                    is_open: boolean;
                    source: string;
                    reason: string | null;
                    windows: Modules.LeadAppointment.Application.Dtos.AvailabilityWindowData[];
                };
                export type AvailabilityExceptionData = {
                    uuid: string;
                    date: string;
                    is_available: boolean;
                    start_time: string | null;
                    end_time: string | null;
                    reason: string | null;
                    source: string;
                    deleted_at: string | null;
                };
                export type AvailabilityExceptionFilterData = {
                    readonly availability: string | null;
                    readonly source: string | null;
                    readonly record_state: string;
                    readonly sort_field: string;
                    readonly sort_order: number;
                    readonly page: number;
                    readonly per_page: number;
                    search: string | null;
                    status: string | null;
                    date_from: string | null;
                    date_to: string | null;
                };
                export type AvailabilityRuleData = {
                    uuid: string;
                    day_of_week: number;
                    day_label: string;
                    start_time: string;
                    end_time: string;
                    is_available: boolean;
                };
                export type AvailabilityWindowData = {
                    start: string;
                    end: string;
                };
                export type AvailabilityWindowFilterData = {
                    from: string | null;
                    to: string | null;
                    region: string | null;
                };
                export type CalendarDayData = {
                    date: string;
                    is_open: boolean;
                    source: string;
                    reason: string | null;
                    windows: Modules.LeadAppointment.Application.Dtos.AvailabilityWindowData[];
                    appointments: Modules.LeadAppointment.Application.Dtos.AppointmentData[];
                };
                export type CalendarEventData = {
                    uuid: string;
                    lead_uuid: string;
                    customer_name: string;
                    starts_at_local: string;
                    timezone: string;
                    status: string;
                    kind: string;
                    region: string;
                    is_emergency: boolean;
                };
                export type CalendarEventsData = {
                    data: Modules.LeadAppointment.Application.Dtos.CalendarEventData[];
                };
                export type CalendarFeedData = {
                    from: string;
                    to: string;
                    timezone: string;
                    days: Modules.LeadAppointment.Application.Dtos.CalendarDayData[];
                };
                export type CalendarWindowFilterData = {
                    from: string;
                    to: string;
                    region: string | null;
                };
                export type CancelAppointmentData = {
                    reason: string;
                };
                export type CaptureLeadData = {
                    firstName: string;
                    lastName: string;
                    companyName: string | null;
                    email: string | null;
                    phone: string | null;
                    address: string | null;
                    address2: string | null;
                    city: string | null;
                    state: string | null;
                    zipCode: string | null;
                    region: string | null;
                    damageDescription: string | null;
                    isEmergency: boolean;
                    smsConsent: boolean;
                    consentTextVersion: string | null;
                    preferredLanguage: string;
                    sourcePage: string | null;
                    utmSource: string | null;
                    utmMedium: string | null;
                    utmCampaign: string | null;
                    utmContent: string | null;
                    utmTerm: string | null;
                    ip: string | null;
                    userAgent: string | null;
                    ownerUuid: string | null;
                    notes: string | null;
                    insuranceProperty: boolean;
                    message: string | null;
                    intentToClaim: boolean | null;
                    followUpDate: string | null;
                    inspectionDate: string | null;
                    inspectionTime: string | null;
                    inspectionStatus: Modules.LeadAppointment.Domain.Enums.InspectionStatus | null;
                    additionalNote: string | null;
                    latitude: number | null;
                    longitude: number | null;
                };
                export type DashboardMetricData = {
                    current: number;
                    previous: number;
                    series: number[];
                };
                export type DashboardStatsData = {
                    leads: Modules.LeadAppointment.Application.Dtos.DashboardMetricData;
                    inspections: Modules.LeadAppointment.Application.Dtos.DashboardMetricData;
                    won: Modules.LeadAppointment.Application.Dtos.DashboardMetricData;
                    appointments: Modules.LeadAppointment.Application.Dtos.DashboardMetricData;
                };
                export type HolidayResyncResultData = {
                    purged: number;
                    created: number;
                };
                export type HolidaySyncResultData = {
                    country: string;
                    created: number;
                    skipped: number;
                };
                export type LeadActivityData = {
                    uuid: string;
                    type: string;
                    outcome: string | null;
                    notes: string | null;
                    occurred_at: string;
                    actor_name: string | null;
                };
                export type LeadBoardColumnData = {
                    status: string;
                    label: string;
                    total: number;
                    leads: Modules.LeadAppointment.Application.Dtos.LeadCardData[];
                };
                export type LeadCardData = {
                    uuid: string;
                    full_name: string;
                    phone: string | null;
                    city: string | null;
                    state: string | null;
                    region: string | null;
                    source: string;
                    status: string;
                    is_emergency: boolean;
                    is_spam: boolean;
                    last_contacted_at: string | null;
                    inspection_at: string | null;
                    created_at: string | null;
                };
                export type LeadData = {
                    uuid: string;
                    first_name: string;
                    last_name: string;
                    full_name: string;
                    company_name: string | null;
                    email: string | null;
                    phone: string | null;
                    address: string | null;
                    address2: string | null;
                    city: string | null;
                    state: string | null;
                    zip_code: string | null;
                    address_line: string;
                    region: string | null;
                    source: string;
                    source_detail: string | null;
                    status: string;
                    owner_uuid: string | null;
                    owner_name: string | null;
                    duplicate_of_uuid: string | null;
                    is_emergency: boolean;
                    is_spam: boolean;
                    spam_score: number;
                    spam_reasons: string[];
                    preferred_language: string;
                    damage_description: string | null;
                    insurance_carrier: string | null;
                    claim_number: string | null;
                    sms_consent: boolean;
                    sms_consent_at: string | null;
                    last_contacted_at: string | null;
                    converted_at: string | null;
                    notes: string | null;
                    attribution: Record<string, string> | null;
                    created_at: string | null;
                    updated_at: string | null;
                    deleted_at: string | null;
                    insurance_property: boolean;
                    message: string | null;
                    intent_to_claim: boolean | null;
                    follow_up_date: string | null;
                    additional_note: string | null;
                    latitude: number | null;
                    longitude: number | null;
                    registration_date: string | null;
                    inspection_date: string | null;
                    inspection_time: string | null;
                    inspection_status: string | null;
                };
                export type LeadFilterData = {
                    readonly pipeline_status: string | null;
                    readonly record_state: string | null;
                    readonly source: string | null;
                    readonly region: string | null;
                    readonly owner_uuid: string | null;
                    readonly emergency: string | null;
                    readonly spam: string | null;
                    readonly converted_from: string | null;
                    readonly converted_to: string | null;
                    readonly sort_field: string;
                    readonly sort_order: number;
                    readonly page: number;
                    readonly per_page: number;
                    search: string | null;
                    status: string | null;
                    date_from: string | null;
                    date_to: string | null;
                };
                export type LeadListItemData = {
                    uuid: string;
                    first_name: string;
                    last_name: string;
                    full_name: string;
                    email: string | null;
                    phone: string | null;
                    city: string | null;
                    state: string | null;
                    region: string | null;
                    source: string;
                    status: string;
                    owner_name: string | null;
                    is_emergency: boolean;
                    is_spam: boolean;
                    last_contacted_at: string | null;
                    created_at: string | null;
                    deleted_at: string | null;
                };
                export type LeadReceiptData = {
                    reference: string;
                    status: string;
                };
                export type LeadSourceReportData = {
                    from: string;
                    to: string;
                    rows: Modules.LeadAppointment.Application.Dtos.LeadSourceReportRowData[];
                    average_first_contact_minutes: number | null;
                };
                export type LeadSourceReportFilterData = {
                    from: string | null;
                    to: string | null;
                };
                export type LeadSourceReportRowData = {
                    source: string;
                    source_label: string;
                    leads: number;
                    appointments: number;
                    won: number;
                    conversion_rate: number;
                    average_first_contact_minutes: number | null;
                };
                export type LogLeadActivityData = {
                    type: Modules.LeadAppointment.Domain.Enums.LeadActivityType;
                    outcome: string | null;
                    notes: string | null;
                    occurredAt: string | null;
                };
                export type MergeLeadData = {
                    duplicateUuid: string;
                };
                export type MetaLeadData = {
                    externalId: string;
                    firstName: string;
                    lastName: string;
                    email: string | null;
                    phone: string | null;
                    companyName: string | null;
                    address: string | null;
                    city: string | null;
                    state: string | null;
                    zipCode: string | null;
                    message: string | null;
                    campaignId: string | null;
                    adsetId: string | null;
                    adId: string | null;
                    formId: string | null;
                    pageId: string | null;
                    fieldData: Record<string, string>;
                };
                export type NewLeadPreviewData = {
                    uuid: string;
                    full_name: string;
                    created_at: string | null;
                };
                export type NewLeadSummaryData = {
                    count: number;
                    latest: Modules.LeadAppointment.Application.Dtos.NewLeadPreviewData[];
                };
                export type RescheduleAppointmentData = {
                    startsAt: string;
                    durationMinutes: number | null;
                    timezone: string | null;
                    reason: string;
                };
                export type SaveAvailabilityExceptionData = {
                    date: string;
                    isAvailable: boolean;
                    startTime: string | null;
                    endTime: string | null;
                    reason: string | null;
                };
                export type SaveAvailabilityRuleData = {
                    dayOfWeek: number;
                    startTime: string;
                    endTime: string;
                    isAvailable: boolean;
                };
                export type ScheduleAppointmentData = {
                    leadUuid: string;
                    kind: Modules.LeadAppointment.Domain.Enums.AppointmentKind;
                    startsAt: string | null;
                    durationMinutes: number | null;
                    timezone: string | null;
                    region: string | null;
                    notes: string | null;
                    isEmergency: boolean;
                };
                export type UpdateLeadData = {
                    firstName: string;
                    lastName: string;
                    companyName: string | null;
                    email: string | null;
                    phone: string | null;
                    address: string | null;
                    address2: string | null;
                    city: string | null;
                    state: string | null;
                    zipCode: string | null;
                    region: string | null;
                    isEmergency: boolean;
                    preferredLanguage: string;
                    damageDescription: string | null;
                    insuranceCarrier: string | null;
                    claimNumber: string | null;
                    notes: string | null;
                    ownerUuid: string | null;
                    insuranceProperty: boolean;
                    message: string | null;
                    intentToClaim: boolean | null;
                    followUpDate: string | null;
                    inspectionDate: string | null;
                    inspectionTime: string | null;
                    inspectionStatus: Modules.LeadAppointment.Domain.Enums.InspectionStatus | null;
                    additionalNote: string | null;
                    latitude: number | null;
                    longitude: number | null;
                };
                export type UpdateLeadStatusData = {
                    status: Modules.LeadAppointment.Domain.Enums.LeadStatus;
                    note: string | null;
                    inspectionDate: string | null;
                    inspectionTime: string | null;
                    inspectionStatus: Modules.LeadAppointment.Domain.Enums.InspectionStatus | null;
                };
            }
        }
        namespace Domain {
            namespace Enums {
                export type AppointmentKind =
                    'inspection' | 'estimate' | 'adjuster_meeting' | 'job_visit' | 'follow_up';
                export type AppointmentStatus =
                    | 'requested'
                    | 'scheduled'
                    | 'confirmed'
                    | 'en_route'
                    | 'on_site'
                    | 'completed'
                    | 'no_show'
                    | 'cancelled';
                export type AvailabilitySource = 'manual' | 'holiday';
                export type DashboardRange = 'last_30_days' | 'this_month' | 'previous_month';
                export type InspectionStatus = 'pending' | 'confirmed' | 'completed' | 'declined';
                export type LeadActivityType = 'call' | 'email' | 'sms' | 'note' | 'meeting';
                export type LeadSource =
                    'website' | 'meta' | 'phone' | 'referral' | 'manual' | 'retell_ai' | 'other';
                export type LeadStatus =
                    | 'new'
                    | 'contacted'
                    | 'qualified'
                    | 'inspection_scheduled'
                    | 'won'
                    | 'lost'
                    | 'nurture';
                export type Region = 'houston' | 'dallas' | 'florida';
            }
        }
        namespace Infrastructure {
            namespace Mail {
                export type AppointmentOfficeEvent = 'scheduled' | 'rescheduled' | 'cancelled';
            }
        }
    }
    namespace MortgageCompanies {
        namespace Data {
            export type MortgageCompanyCollectionData = {
                data: Modules.MortgageCompanies.Data.MortgageCompanyData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type MortgageCompanyData = {
                uuid: string;
                mortgage_company_name: string;
                address: string | null;
                phone: string | null;
                email: string | null;
                website: string | null;
                source_url: string | null;
                verified_at: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type MortgageCompanyDetailData = {
                data: Modules.MortgageCompanies.Data.MortgageCompanyData;
            };
            export type MortgageCompanyFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Portfolios {
        namespace Data {
            export type PortfolioCollectionData = {
                data: Modules.Portfolios.Data.PortfolioData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type PortfolioData = {
                uuid: string;
                title: string;
                description: string | null;
                status: string;
                project_type_uuid: string | null;
                project_type_title: string | null;
                cover_url: string | null;
                images_count: number;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type PortfolioDetailData = {
                data: Modules.Portfolios.Data.PortfolioData;
                images: Modules.Portfolios.Data.PortfolioImageData[];
            };
            export type PortfolioFilterData = {
                status: string | null;
                projectType: string | null;
                createdFrom: string | null;
                createdTo: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type PortfolioImageData = {
                uuid: string;
                url: string;
                position: number;
            };
            export type ProjectTypeCollectionData = {
                data: Modules.Portfolios.Data.ProjectTypeData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ProjectTypeData = {
                uuid: string;
                title: string;
                description: string | null;
                service_category_uuid: string;
                service_category_name: string;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ProjectTypeDetailData = {
                data: Modules.Portfolios.Data.ProjectTypeData;
            };
            export type ProjectTypeFilterData = {
                serviceCategory: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
        namespace Enums {
            export type PortfolioStatus = 'active' | 'inactive';
        }
    }
    namespace Post {
        namespace Application {
            namespace DTOs {
                export type GeneratePostContentData = {
                    topic: string;
                    provider: string;
                    model: string;
                    angle: string | null;
                    keyTrend: string | null;
                    imageMode: Modules.Post.Domain.Enums.PostImageMode;
                };
                export type GeneratedPostContentData = {
                    title: string;
                    content: string;
                    excerpt: string;
                    meta_title: string;
                    meta_description: string;
                    meta_keywords: string;
                    image_mode: Modules.Post.Domain.Enums.PostImageMode;
                    cover_image_path: string | null;
                    cover_image_url: string | null;
                    image_prompts: {
                        background: string;
                        content: string;
                    };
                    provider: string;
                    seo_score: number;
                    eeat_score: number;
                    virality_score: number;
                    roi_score: number;
                    human_writing_index: number;
                    ai_detection_risk: number;
                    all_scores_pass: boolean;
                    iterations_required: number;
                    quality_warning: boolean;
                    quality_warning_message: string | null;
                    overall_score_avg: number;
                    scores: Record<string, number>;
                    eeat_analysis: {
                        experience_signals: string[];
                        expertise_signals: string[];
                        authoritativeness_signals: string[];
                        trustworthiness_signals: string[];
                    };
                    optimization_suggestions: string[];
                    seo_analysis: {
                        primary_keyword: string;
                        lsi_keywords: string[];
                    };
                    evaluator_provider: string;
                    image_error: string | null;
                };
                export type PostAiGenerationData = {
                    uuid: string;
                    topic: string;
                    provider: string;
                    model: string;
                    image_mode: string;
                    status: string;
                    label: string;
                    stage_message: string | null;
                    progress: number;
                    iteration: number;
                    max_iterations: number;
                    is_terminal: boolean;
                    result: Modules.Post.Application.DTOs.GeneratedPostContentData | null;
                    error_message: string | null;
                };
                export type PostAiOptionsData = {
                    providers: Modules.Post.Application.DTOs.PostAiProviderOptionData[];
                    default_provider: string;
                    image_provider: string;
                    image_model: string;
                    image_size: string;
                    max_iterations: number;
                    daily_generations: number;
                    daily_topic_requests: number;
                };
                export type PostAiProviderOptionData = {
                    value: string;
                    label: string;
                    model: string;
                    is_default: boolean;
                    configured: boolean;
                    reserved_for_evaluation: boolean;
                };
                export type PostCategoryData = {
                    uuid: string;
                    name: string;
                    slug: string;
                };
                export type PostCollectionData = {
                    data: Modules.Post.Application.DTOs.PostListData[];
                    meta: Modules.Post.Application.DTOs.PostPageMetaData;
                };
                export type PostContentDraftData = {
                    title: string;
                    content: string;
                    excerpt: string;
                    meta_title: string;
                    meta_description: string;
                    meta_keywords: string;
                    cover_image_concept: {
                        title: string;
                        visual: string;
                    };
                    seo_analysis: {
                        primary_keyword: string;
                        lsi_keywords: string[];
                    };
                    provider: string;
                };
                export type PostData = {
                    uuid: string;
                    title: string;
                    slug: string;
                    content: string;
                    excerpt: string | null;
                    cover_image_url: string | null;
                    meta_title: string | null;
                    meta_description: string | null;
                    meta_keywords: string | null;
                    category: Modules.Post.Application.DTOs.PostCategoryData;
                    author_uuid: string | null;
                    author_name: string | null;
                    status: Modules.Post.Domain.Enums.PostStatus;
                    scheduled_at: string | null;
                    published_at: string | null;
                    is_ai_generated: boolean;
                    ai_provider: string | null;
                    seo_score: number | null;
                    eeat_score: number | null;
                    human_writing_index: number | null;
                    ai_detection_risk: number | null;
                    is_deleted: boolean;
                };
                export type PostEvaluationData = {
                    scores: Record<string, number>;
                    explanations: Record<string, string>;
                    eeat_analysis: {
                        experience_signals: string[];
                        expertise_signals: string[];
                        authoritativeness_signals: string[];
                        trustworthiness_signals: string[];
                    };
                    ai_detection_risk: number;
                    optimization_suggestions: string[];
                    all_scores_pass: boolean;
                    overall_average: number;
                    evaluator_provider: string;
                };
                export type PostFilterData = {
                    category_uuid: string | null;
                    trashed: boolean;
                    sort_field: string;
                    sort_order: number;
                    search: string | null;
                    status: string | null;
                    date_from: string | null;
                    date_to: string | null;
                };
                export type PostInputData = {
                    title: string;
                    content: string;
                    excerpt: string | null;
                    metaTitle: string | null;
                    metaDescription: string | null;
                    metaKeywords: string | null;
                    categoryUuid: string;
                    status: string;
                    scheduledAt: string | null;
                    coverImagePath: string | null;
                    removeCover: boolean;
                    generationUuid: string | null;
                };
                export type PostListData = {
                    uuid: string;
                    title: string;
                    slug: string;
                    excerpt: string | null;
                    cover_image_url: string | null;
                    meta_title: string | null;
                    meta_description: string | null;
                    meta_keywords: string | null;
                    category: Modules.Post.Application.DTOs.PostCategoryData;
                    author_uuid: string | null;
                    author_name: string | null;
                    status: Modules.Post.Domain.Enums.PostStatus;
                    scheduled_at: string | null;
                    published_at: string | null;
                    is_ai_generated: boolean;
                    ai_provider: string | null;
                    seo_score: number | null;
                    eeat_score: number | null;
                    human_writing_index: number | null;
                    ai_detection_risk: number | null;
                    is_deleted: boolean;
                };
                export type PostMutationErrorData = {
                    message: string;
                };
                export type PostMutationResultData = {
                    success: boolean;
                    affected: number;
                };
                export type PostPageMetaData = {
                    current_page: number;
                    per_page: number;
                    total: number;
                    last_page: number;
                };
                export type PostPublicCollectionData = {
                    data: Modules.Post.Application.DTOs.PostPublicData[];
                    meta: Modules.Post.Application.DTOs.PostPageMetaData;
                };
                export type PostPublicData = {
                    uuid: string;
                    title: string;
                    slug: string;
                    excerpt: string | null;
                    content: string | null;
                    cover_image_url: string | null;
                    meta_title: string | null;
                    meta_description: string | null;
                    meta_keywords: string | null;
                    category: Modules.Post.Application.DTOs.PostCategoryData;
                    published_at: string | null;
                };
                export type PostPublicDetailData = {
                    data: Modules.Post.Application.DTOs.PostPublicData;
                };
                export type PostTopicIdeaData = {
                    title: string;
                    angle: string;
                    hook: string;
                    estimated_virality: number;
                    estimated_roi: number;
                    eeat_potential: number;
                    why_it_works: string;
                    key_trend: string;
                };
                export type PublicPostFilterData = {
                    search: string | null;
                    categoryUuid: string | null;
                    sort: string;
                };
                export type RenderedCoverImageData = {
                    prompts: {
                        background: string;
                        content: string;
                    };
                    path: string | null;
                    url: string | null;
                    error_message: string | null;
                };
                export type SuggestPostTopicsData = {
                    categoryUuid: string;
                    topic: string | null;
                    provider: string | null;
                };
            }
        }
        namespace Domain {
            namespace Enums {
                export type PostAiGenerationStatus =
                    | 'draft'
                    | 'queued'
                    | 'researching'
                    | 'writing'
                    | 'judging'
                    | 'generating_image'
                    | 'completed'
                    | 'failed';
                export type PostImageMode = 'full' | 'base' | 'none';
                export type PostStatus = 'draft' | 'published' | 'scheduled';
            }
        }
    }
    namespace Products {
        namespace Data {
            export type CategoryProductCollectionData = {
                data: Modules.Products.Data.CategoryProductData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type CategoryProductData = {
                uuid: string;
                category_product_name: string;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type CategoryProductDetailData = {
                data: Modules.Products.Data.CategoryProductData;
            };
            export type CategoryProductFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type ProductCollectionData = {
                data: Modules.Products.Data.ProductData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ProductData = {
                uuid: string;
                product_name: string;
                product_description: string | null;
                price: string | null;
                unit: string | null;
                order_position: string | null;
                category_uuid: string;
                category_name: string;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ProductDetailData = {
                data: Modules.Products.Data.ProductData;
            };
            export type ProductFilterData = {
                category: string | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace PublicCompanies {
        namespace Data {
            export type PublicCompanyCollectionData = {
                data: Modules.PublicCompanies.Data.PublicCompanyData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type PublicCompanyData = {
                uuid: string;
                public_company_name: string;
                unit: string | null;
                address: string | null;
                phone: string | null;
                email: string | null;
                website: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type PublicCompanyDetailData = {
                data: Modules.PublicCompanies.Data.PublicCompanyData;
            };
            export type PublicCompanyFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace ScopeSheets {
        namespace Data {
            export type ScopeSheetData = {
                uuid: string;
                description: string | null;
                created_by: string;
                updated_at: string | null;
                front_house_photos: Modules.ScopeSheets.Data.ScopeSheetPhotoData[];
                house_number_photos: Modules.ScopeSheets.Data.ScopeSheetPhotoData[];
                zones: Modules.ScopeSheets.Data.ScopeSheetZoneData[];
                registered_at: string | null;
                pdf_current: boolean;
            };
            export type ScopeSheetLinkData = {
                url: string;
                expires_at: string;
            };
            export type ScopeSheetPageData = {
                claim_uuid: string;
                claim_reference: string;
                claimant_name: string;
                address: string;
                max_front_house_photos: number;
                max_house_number_photos: number;
                max_zones: number;
                max_zone_photos: number;
                max_total_zone_photos: number;
                max_upload_batch: number;
            };
            export type ScopeSheetPhotoData = {
                uuid: string;
                url: string;
            };
            export type ScopeSheetZoneData = {
                uuid: string;
                zone_name: string;
                position: number;
                notes: string | null;
                photos: Modules.ScopeSheets.Data.ScopeSheetPhotoData[];
            };
        }
        namespace Enums {
            export type PresentationPhotoType = 'front_house' | 'house_number';
        }
    }
    namespace ServiceCategories {
        namespace Data {
            export type ServiceCategoryCollectionData = {
                data: Modules.ServiceCategories.Data.ServiceCategoryData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ServiceCategoryData = {
                uuid: string;
                category: string;
                type: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ServiceCategoryDetailData = {
                data: Modules.ServiceCategories.Data.ServiceCategoryData;
            };
            export type ServiceCategoryFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace SocialMedia {
        namespace Application {
            namespace DTOs {
                export type ContentEvaluationData = {
                    scores: Modules.SocialMedia.Application.DTOs.ScoreSetData;
                    eeat_analysis: {
                        experience_signals: string[];
                        expertise_signals: string[];
                        authoritativeness_signals: string[];
                        trustworthiness_signals: string[];
                    };
                    optimization_suggestions: string[];
                    ai_detection_risk: {
                        value: number;
                        label: string;
                        explanation: string;
                    };
                    evaluator_provider: string;
                };
                export type GenerateSocialMediaContentData = {
                    topic: string;
                    provider: string;
                    language: string;
                    business_goal: string;
                    brand_voice: string;
                    funnel_stage: string;
                    angle: string | null;
                    hook: string | null;
                    key_trend: string | null;
                    niche: string | null;
                    audience: string | null;
                    image_mode: Modules.SocialMedia.Domain.Enums.SocialMediaImageMode;
                    generate_voiceover: boolean;
                };
                export type GeneratedSocialMediaContentData = {
                    headline: string;
                    body: string;
                    call_to_action: string;
                    hashtags: string[];
                    platforms: Record<
                        string,
                        Modules.SocialMedia.Application.DTOs.PlatformContentData
                    >;
                    cover_image_concept: Modules.SocialMedia.Application.DTOs.ImageConceptData;
                    research_sources: {
                        source: string;
                        relevance: string;
                        key_insight: string;
                        used_in: string[];
                    }[];
                    tavily_data_used: string[];
                    provider: string;
                    cover_image_prompt: string;
                    cover_image_path: string | null;
                    cover_image_url: string | null;
                };
                export type ImageConceptData = {
                    title: string;
                    visual: string;
                    route: string;
                    svg_steps: string[];
                };
                export type PlatformContentData = {
                    platform: string;
                    adapted_content: string;
                    character_count: number;
                    hashtags: string[];
                    image_concept: Modules.SocialMedia.Application.DTOs.ImageConceptData;
                    is_thread: boolean;
                    thread_tweets: string[];
                    video_package: Modules.SocialMedia.Application.DTOs.VideoPackageData | null;
                    image_prompt: string;
                    image_path: string | null;
                    image_url: string | null;
                    voiceover_audio_path: string | null;
                    voiceover_audio_url: string | null;
                };
                export type ScoreResultData = {
                    value: number;
                    threshold: number;
                    passes: boolean;
                    factors: Record<string, number>;
                    explanation: string;
                };
                export type ScoreSetData = {
                    human_writing_index: Modules.SocialMedia.Application.DTOs.ScoreResultData;
                    virality_score: Modules.SocialMedia.Application.DTOs.ScoreResultData;
                    engagement_score: Modules.SocialMedia.Application.DTOs.ScoreResultData;
                    roi_score: Modules.SocialMedia.Application.DTOs.ScoreResultData;
                    trend_alignment: Modules.SocialMedia.Application.DTOs.ScoreResultData;
                    all_scores_pass: boolean;
                    overall_average: number;
                };
                export type SocialMediaContentCollectionData = {
                    data: Modules.SocialMedia.Application.DTOs.SocialMediaContentListItemData[];
                    meta: Modules.SocialMedia.Application.DTOs.SocialMediaPageMetaData;
                };
                export type SocialMediaContentData = {
                    uuid: string;
                    niche: string | null;
                    topic: string;
                    angle: string | null;
                    hook: string | null;
                    key_trend: string | null;
                    audience: string | null;
                    business_goal: string;
                    brand_voice: string;
                    funnel_stage: string;
                    language: string;
                    provider: string;
                    status: string;
                    scheduled_at: string | null;
                    published_at: string | null;
                    headline: string | null;
                    body: string | null;
                    call_to_action: string | null;
                    hashtags: string[];
                    platforms: Modules.SocialMedia.Application.DTOs.SocialMediaContentPlatformData[];
                    cover_image_url: string | null;
                    cover_image_prompt: string | null;
                    scores: Modules.SocialMedia.Application.DTOs.ScoreSetData | null;
                    overall_score_avg: number | null;
                    all_scores_pass: boolean;
                    quality_warning: boolean;
                    quality_warning_message: string | null;
                    is_suspended: boolean;
                    created_at: string;
                    author_name: string | null;
                };
                export type SocialMediaContentFilterData = {
                    search: string | null;
                    status: string | null;
                    date_from: string | null;
                    date_to: string | null;
                };
                export type SocialMediaContentListItemData = {
                    uuid: string;
                    topic: string;
                    status: string;
                    business_goal: string;
                    funnel_stage: string;
                    language: string;
                    provider: string;
                    overall_score_avg: number | null;
                    all_scores_pass: boolean;
                    quality_warning: boolean;
                    cover_image_url: string | null;
                    scheduled_at: string | null;
                    published_at: string | null;
                    created_at: string;
                    author_name: string | null;
                    is_suspended: boolean;
                };
                export type SocialMediaContentPlatformData = {
                    platform: string;
                    adapted_content: string;
                    character_count: number;
                    hashtags: string[];
                    is_thread: boolean;
                    thread_tweets: string[];
                    image_url: string | null;
                    image_prompt: string;
                };
                export type SocialMediaExportData = {
                    uuid: string;
                    status: string;
                    download_url: string | null;
                    error: string | null;
                    created_at: string;
                    expires_at: string | null;
                };
                export type SocialMediaIdeaData = {
                    uuid: string;
                    niche: string | null;
                    title: string;
                    angle: string | null;
                    hook: string | null;
                    key_trend: string | null;
                    audience: string | null;
                    platform: string | null;
                    funnel_stage: string | null;
                    business_goal: string | null;
                    source: string;
                    created_at: string;
                    updated_at: string;
                };
                export type SocialMediaIdeaInputData = {
                    title: string;
                    niche: string | null;
                    angle: string | null;
                    hook: string | null;
                    key_trend: string | null;
                    audience: string | null;
                    platform: string | null;
                    funnel_stage: string | null;
                    business_goal: string | null;
                };
                export type SocialMediaPageMetaData = {
                    current_page: number;
                    per_page: number;
                    total: number;
                    last_page: number;
                };
                export type SocialMediaPlatformImageData = {
                    path: string | null;
                    url: string | null;
                    prompt: string;
                };
                export type SocialMediaPlatformUpdateData = {
                    platform: string;
                    adapted_content: string;
                    hashtags: string[];
                    is_thread: boolean;
                    thread_tweets: string[];
                };
                export type SocialMediaTopicIdeaData = {
                    title: string;
                    angle: string;
                    hook: string;
                    platform: string;
                    estimated_virality: number;
                    estimated_engagement: string;
                    estimated_roi: number;
                    difficulty: string;
                    why_it_works: string;
                    key_trend: string;
                    suggested_format: string;
                    content_type: string;
                    funnel_stage: string;
                };
                export type SuggestSocialMediaTopicsData = {
                    provider: string;
                    language: string;
                    niche: string | null;
                    audience: string | null;
                    business_goal: string | null;
                    persist: boolean;
                };
                export type UpdateSocialMediaContentData = {
                    headline: string;
                    body: string;
                    call_to_action: string;
                    hashtags: string[];
                    status: string;
                    scheduled_at: string | null;
                    platforms:
                        Modules.SocialMedia.Application.DTOs.SocialMediaPlatformUpdateData[] | null;
                };
                export type VideoPackageData = {
                    scenes: Modules.SocialMedia.Application.DTOs.VideoSceneData[];
                    clean_script: string;
                    sound_suggestion: string;
                    target_duration_seconds: number;
                    creative_style: string;
                };
                export type VideoSceneData = {
                    time_range: string;
                    action: string;
                    on_screen_text: string;
                    voiceover_line: string;
                    visual_prompt: string;
                };
            }
            namespace ReadModels {
                export type SocialMediaContentPublicReadModel = {
                    uuid: string;
                    topic: string;
                    headline: string | null;
                    body: string | null;
                    call_to_action: string | null;
                    hashtags: string[];
                    cover_image_url: string | null;
                    funnel_stage: string;
                    language: string;
                    platforms: Record<
                        string,
                        {
                            platform: string;
                            adapted_content: string;
                            hashtags: string[];
                            image_url: string | null;
                        }
                    > | null;
                    published_at: string | null;
                };
            }
        }
        namespace Domain {
            namespace Enums {
                export type BrandVoice =
                    'professional' | 'conversational' | 'trendy' | 'inspirational' | 'humorous';
                export type BusinessGoal =
                    'awareness' | 'engagement' | 'viral' | 'leads' | 'sales' | 'community';
                export type ContentLanguage = 'es' | 'en' | 'pt-PT';
                export type FunnelStage = 'tofu' | 'mofu' | 'bofu';
                export type SocialMediaContentStatus =
                    'draft' | 'generating' | 'ready' | 'needs_review' | 'published' | 'scheduled';
                export type SocialMediaImageMode = 'full' | 'base' | 'none';
            }
        }
    }
    namespace TaxDocuments {
        namespace Data {
            export type TaxPayeeCollectionData = {
                data: Modules.TaxDocuments.Data.TaxPayeeData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type TaxPayeeData = {
                uuid: string;
                kind: Modules.TaxDocuments.Enums.PayeeKind;
                display_name: string;
                current_form: Modules.TaxDocuments.Data.W9FormData | null;
                forms: Modules.TaxDocuments.Data.W9FormData[];
            };
            export type TaxPayeeFilterData = {
                search: string | null;
                kind: Modules.TaxDocuments.Enums.PayeeKind | null;
                page: number;
                per_page: number;
            };
            export type W9CertificationData = {
                revision: string;
                wording: string;
                sha256: string;
                item2_struck: boolean;
                draft_sha256: string;
            };
            export type W9FormAbilitiesData = {
                uuid: string;
                edit: boolean;
                delete: boolean;
                sign: boolean;
                file_signed_copy: boolean;
                download: boolean;
            };
            export type W9FormData = {
                uuid: string;
                version: number;
                status: Modules.TaxDocuments.Enums.W9Status;
                form_revision: string;
                name: string | null;
                business_name: string | null;
                tax_classification: Modules.TaxDocuments.Enums.TaxClassification | null;
                llc_classification: Modules.TaxDocuments.Enums.LlcClassification | null;
                other_classification: string | null;
                has_foreign_partners: boolean;
                exempt_payee_code: string | null;
                fatca_code: string | null;
                address: string | null;
                address_2: string | null;
                city: string | null;
                state: string | null;
                zip_code: string | null;
                requester_name_address: string | null;
                account_numbers: string | null;
                tin_type: Modules.TaxDocuments.Enums.TinType | null;
                masked_tin: string | null;
                backup_withholding: boolean;
                signed_by_name: string | null;
                signed_at: string | null;
                signed_on: string | null;
                has_signed_copy: boolean;
                created_at: string | null;
            };
        }
        namespace Enums {
            export type LlcClassification = 'C' | 'S' | 'P';
            export type PayeeKind = 'company' | 'individual' | 'vendor';
            export type TaxClassification =
                | 'individual'
                | 'c_corporation'
                | 's_corporation'
                | 'partnership'
                | 'trust_estate'
                | 'llc'
                | 'other';
            export type TinType = 'ssn' | 'ein';
            export type W9Status = 'draft' | 'signed' | 'superseded' | 'rejected';
        }
    }
    namespace TypeDamages {
        namespace Data {
            export type TypeDamageCollectionData = {
                data: Modules.TypeDamages.Data.TypeDamageData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type TypeDamageData = {
                uuid: string;
                type_damage_name: string;
                description: string | null;
                severity: Shared.Domain.Enums.Severity;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type TypeDamageDetailData = {
                data: Modules.TypeDamages.Data.TypeDamageData;
            };
            export type TypeDamageFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
    }
    namespace Users {
        namespace Data {
            export type ActivationUserData = {
                readonly name: string;
                readonly email: string;
            };
            export type AssignPermissionsData = {
                readonly permissions: string[];
            };
            export type AssignRolesData = {
                readonly roles: string[];
            };
            export type BulkActionResultData = {
                readonly updated: number;
                readonly skipped: Modules.Users.Data.BulkSkipData[];
            };
            export type BulkSkipData = {
                readonly uuid: string;
                readonly reason: string;
            };
            export type CreateUserData = {
                readonly first_name: string;
                readonly email: string;
                readonly last_name: string | null;
                readonly username: string | null;
                readonly phone: string | null;
                readonly date_of_birth: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly gender: string | null;
                readonly roles: string[];
                readonly permissions: string[];
                readonly send_invitation: boolean;
                readonly temporary_password: string | null;
            };
            export type ManagedUserData = {
                readonly uuid: string;
                readonly first_name: string;
                readonly last_name: string | null;
                readonly name: string;
                readonly username: string | null;
                readonly email: string;
                readonly email_verified: boolean;
                readonly status: Modules.Users.Enums.UserStatus;
                readonly status_label: string;
                readonly invitation_sent_at: string | null;
                readonly activated_at: string | null;
                readonly suspended_at: string | null;
                readonly must_change_password: boolean;
                readonly phone: string | null;
                readonly date_of_birth: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly gender: string | null;
                readonly roles: string[];
                readonly is_super_admin: boolean;
                readonly direct_permissions: string[];
                readonly deleted_at: string | null;
                readonly created_at: string | null;
                readonly updated_at: string | null;
            };
            export type RoleOptionData = {
                readonly name: string;
                readonly permissions: string[];
            };
            export type UpdateUserData = {
                readonly first_name: string;
                readonly email: string;
                readonly last_name: string | null;
                readonly username: string | null;
                readonly phone: string | null;
                readonly date_of_birth: string | null;
                readonly address: string | null;
                readonly address_2: string | null;
                readonly zip_code: string | null;
                readonly city: string | null;
                readonly state: string | null;
                readonly country: string | null;
                readonly latitude: number | null;
                readonly longitude: number | null;
                readonly gender: string | null;
            };
            export type UserAccessCatalogData = {
                readonly roles: Modules.Users.Data.RoleOptionData[];
                readonly permissions: string[];
            };
            export type UserAvailabilityData = {
                readonly available: boolean;
                readonly message: string;
            };
            export type UserFilterData = {
                readonly account_status: string | null;
                readonly role: string[];
                readonly permission: string | null;
                readonly sort_field: string;
                readonly sort_order: number;
                readonly page: number;
                readonly per_page: number;
                search: string | null;
                status: string | null;
                date_from: string | null;
                date_to: string | null;
            };
        }
        namespace Enums {
            export type UserStatus = 'invited' | 'active' | 'suspended';
        }
    }
    namespace Zones {
        namespace Data {
            export type ZoneCollectionData = {
                data: Modules.Zones.Data.ZoneData[];
                current_page: number;
                per_page: number;
                total: number;
            };
            export type ZoneData = {
                uuid: string;
                zone_name: string;
                zone_type: Modules.Zones.Enums.ZoneType;
                code: string | null;
                description: string | null;
                created_by: string | null;
                created_at: string | null;
                updated_at: string | null;
                deleted_at: string | null;
            };
            export type ZoneDetailData = {
                data: Modules.Zones.Data.ZoneData;
            };
            export type ZoneFilterData = {
                zoneType: Modules.Zones.Enums.ZoneType | null;
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
        }
        namespace Enums {
            export type ZoneType = 'interior' | 'exterior' | 'roof';
        }
    }
}
declare namespace Shared {
    namespace Application {
        namespace DTOs {
            export type BulkUuidsData = {
                uuids: string[];
            };
            export type CatalogAvailabilityData = {
                available: boolean;
                blocking: boolean;
                message: string;
            };
            export type CatalogBulkResultData = {
                affected: number;
            };
            export type CatalogFilterData = {
                search: string | null;
                trashed: boolean;
                sort: string;
                page: number;
                perPage: number;
            };
            export type ClientErrorReportData = {
                kind: Shared.Domain.Enums.ClientErrorKind;
                name: string;
                path: string;
                info: string | null;
                source: string | null;
            };
            export type CookieConsentData = {
                readonly message: string;
                readonly acceptLabel: string;
                readonly endpoint: string;
            };
            export type SelectOptionData = {
                value: string;
                label: string;
            };
            export type SoftDeleteFilterData = {
                search: string | null;
                status: string | null;
                date_from: string | null;
                date_to: string | null;
            };
        }
    }
    namespace Domain {
        namespace Enums {
            export type BillingUnit = 'UNIT' | 'HOUR' | 'SESSION' | 'DAY' | 'MONTH';
            export type ClientErrorKind =
                'render' | 'vue' | 'script' | 'promise' | 'chunk' | 'query' | 'network';
            export type Currency = 'EUR' | 'USD' | 'GBP';
            export type Permission =
                | 'VIEW_ANY_USER'
                | 'VIEW_USER'
                | 'CREATE_USER'
                | 'UPDATE_USER'
                | 'DELETE_USER'
                | 'RESTORE_USER'
                | 'BULK_DELETE_USER'
                | 'BULK_RESTORE_USER'
                | 'EXPORT_USER'
                | 'ASSIGN_ROLES_USER'
                | 'ASSIGN_PERMISSIONS_USER'
                | 'VIEW_ANY_ROLE'
                | 'CREATE_ROLE'
                | 'UPDATE_ROLE'
                | 'DELETE_ROLE'
                | 'EXPORT_ROLE'
                | 'VIEW_ANY_PERMISSION'
                | 'CREATE_PERMISSION'
                | 'UPDATE_PERMISSION'
                | 'DELETE_PERMISSION'
                | 'EXPORT_PERMISSION'
                | 'VIEW_ANY_ACTIVITY_LOGS'
                | 'VIEW_ACTIVITY_LOGS'
                | 'EXPORT_ACTIVITY_LOGS'
                | 'VIEW_ANY_CONTACT_SUPPORT'
                | 'VIEW_CONTACT_SUPPORT'
                | 'UPDATE_CONTACT_SUPPORT'
                | 'DELETE_CONTACT_SUPPORT'
                | 'RESTORE_CONTACT_SUPPORT'
                | 'BULK_DELETE_CONTACT_SUPPORT'
                | 'BULK_RESTORE_CONTACT_SUPPORT'
                | 'VIEW_ANY_BLOG_CATEGORY'
                | 'VIEW_BLOG_CATEGORY'
                | 'CREATE_BLOG_CATEGORY'
                | 'UPDATE_BLOG_CATEGORY'
                | 'DELETE_BLOG_CATEGORY'
                | 'RESTORE_BLOG_CATEGORY'
                | 'BULK_DELETE_BLOG_CATEGORY'
                | 'BULK_RESTORE_BLOG_CATEGORY'
                | 'EXPORT_BLOG_CATEGORY'
                | 'VIEW_ANY_POST'
                | 'VIEW_POST'
                | 'CREATE_POST'
                | 'UPDATE_POST'
                | 'DELETE_POST'
                | 'RESTORE_POST'
                | 'BULK_DELETE_POST'
                | 'BULK_RESTORE_POST'
                | 'EXPORT_POST'
                | 'VIEW_ANY_SOCIAL_MEDIA'
                | 'VIEW_SOCIAL_MEDIA'
                | 'CREATE_SOCIAL_MEDIA'
                | 'UPDATE_SOCIAL_MEDIA'
                | 'DELETE_SOCIAL_MEDIA'
                | 'RESTORE_SOCIAL_MEDIA'
                | 'BULK_DELETE_SOCIAL_MEDIA'
                | 'BULK_RESTORE_SOCIAL_MEDIA'
                | 'EXPORT_SOCIAL_MEDIA'
                | 'PUBLISH_SOCIAL_MEDIA'
                | 'VIEW_ANY_CAMPAIGNS'
                | 'VIEW_CAMPAIGNS'
                | 'CREATE_CAMPAIGNS'
                | 'UPDATE_CAMPAIGNS'
                | 'DELETE_CAMPAIGNS'
                | 'RESTORE_CAMPAIGNS'
                | 'BULK_DELETE_CAMPAIGNS'
                | 'BULK_RESTORE_CAMPAIGNS'
                | 'EXPORT_CAMPAIGNS'
                | 'PUBLISH_CAMPAIGNS'
                | 'GENERATE_CAMPAIGNS'
                | 'VIEW_ANY_BACKUPS'
                | 'VIEW_BACKUPS'
                | 'DOWNLOAD_BACKUPS'
                | 'CREATE_BACKUPS'
                | 'DELETE_BACKUPS'
                | 'RESTORE_BACKUPS'
                | 'BULK_DELETE_BACKUPS'
                | 'BULK_RESTORE_BACKUPS'
                | 'EXPORT_BACKUPS'
                | 'VIEW_ANY_LEAD'
                | 'VIEW_LEAD'
                | 'CREATE_LEAD'
                | 'UPDATE_LEAD'
                | 'DELETE_LEAD'
                | 'RESTORE_LEAD'
                | 'BULK_DELETE_LEAD'
                | 'BULK_RESTORE_LEAD'
                | 'EXPORT_LEAD'
                | 'VIEW_ANY_APPOINTMENT'
                | 'VIEW_APPOINTMENT'
                | 'CREATE_APPOINTMENT'
                | 'UPDATE_APPOINTMENT'
                | 'DELETE_APPOINTMENT'
                | 'RESTORE_APPOINTMENT'
                | 'BULK_DELETE_APPOINTMENT'
                | 'BULK_RESTORE_APPOINTMENT'
                | 'EXPORT_APPOINTMENT'
                | 'VIEW_ANY_AVAILABILITY_RULE'
                | 'CREATE_AVAILABILITY_RULE'
                | 'UPDATE_AVAILABILITY_RULE'
                | 'DELETE_AVAILABILITY_RULE'
                | 'RESTORE_AVAILABILITY_RULE'
                | 'BULK_DELETE_AVAILABILITY_RULE'
                | 'BULK_RESTORE_AVAILABILITY_RULE'
                | 'VIEW_ANY_AVAILABILITY_EXCEPTION'
                | 'CREATE_AVAILABILITY_EXCEPTION'
                | 'UPDATE_AVAILABILITY_EXCEPTION'
                | 'DELETE_AVAILABILITY_EXCEPTION'
                | 'RESTORE_AVAILABILITY_EXCEPTION'
                | 'BULK_DELETE_AVAILABILITY_EXCEPTION'
                | 'BULK_RESTORE_AVAILABILITY_EXCEPTION'
                | 'EXPORT_AVAILABILITY_EXCEPTION'
                | 'VIEW_ANY_INSURANCE_COMPANY'
                | 'VIEW_INSURANCE_COMPANY'
                | 'CREATE_INSURANCE_COMPANY'
                | 'UPDATE_INSURANCE_COMPANY'
                | 'DELETE_INSURANCE_COMPANY'
                | 'RESTORE_INSURANCE_COMPANY'
                | 'BULK_DELETE_INSURANCE_COMPANY'
                | 'BULK_RESTORE_INSURANCE_COMPANY'
                | 'VIEW_ANY_TYPE_DAMAGE'
                | 'VIEW_TYPE_DAMAGE'
                | 'CREATE_TYPE_DAMAGE'
                | 'UPDATE_TYPE_DAMAGE'
                | 'DELETE_TYPE_DAMAGE'
                | 'RESTORE_TYPE_DAMAGE'
                | 'BULK_DELETE_TYPE_DAMAGE'
                | 'BULK_RESTORE_TYPE_DAMAGE'
                | 'VIEW_ANY_CAUSE_OF_LOSS'
                | 'VIEW_CAUSE_OF_LOSS'
                | 'CREATE_CAUSE_OF_LOSS'
                | 'UPDATE_CAUSE_OF_LOSS'
                | 'DELETE_CAUSE_OF_LOSS'
                | 'RESTORE_CAUSE_OF_LOSS'
                | 'BULK_DELETE_CAUSE_OF_LOSS'
                | 'BULK_RESTORE_CAUSE_OF_LOSS'
                | 'VIEW_ANY_SERVICE_CATEGORY'
                | 'VIEW_SERVICE_CATEGORY'
                | 'CREATE_SERVICE_CATEGORY'
                | 'UPDATE_SERVICE_CATEGORY'
                | 'DELETE_SERVICE_CATEGORY'
                | 'RESTORE_SERVICE_CATEGORY'
                | 'BULK_DELETE_SERVICE_CATEGORY'
                | 'BULK_RESTORE_SERVICE_CATEGORY'
                | 'VIEW_ANY_PUBLIC_COMPANY'
                | 'VIEW_PUBLIC_COMPANY'
                | 'CREATE_PUBLIC_COMPANY'
                | 'UPDATE_PUBLIC_COMPANY'
                | 'DELETE_PUBLIC_COMPANY'
                | 'RESTORE_PUBLIC_COMPANY'
                | 'BULK_DELETE_PUBLIC_COMPANY'
                | 'BULK_RESTORE_PUBLIC_COMPANY'
                | 'VIEW_ANY_ALLIANCE_COMPANY'
                | 'VIEW_ALLIANCE_COMPANY'
                | 'CREATE_ALLIANCE_COMPANY'
                | 'UPDATE_ALLIANCE_COMPANY'
                | 'DELETE_ALLIANCE_COMPANY'
                | 'RESTORE_ALLIANCE_COMPANY'
                | 'BULK_DELETE_ALLIANCE_COMPANY'
                | 'BULK_RESTORE_ALLIANCE_COMPANY'
                | 'VIEW_ANY_MORTGAGE_COMPANY'
                | 'VIEW_MORTGAGE_COMPANY'
                | 'CREATE_MORTGAGE_COMPANY'
                | 'UPDATE_MORTGAGE_COMPANY'
                | 'DELETE_MORTGAGE_COMPANY'
                | 'RESTORE_MORTGAGE_COMPANY'
                | 'BULK_DELETE_MORTGAGE_COMPANY'
                | 'BULK_RESTORE_MORTGAGE_COMPANY'
                | 'VIEW_ANY_PRODUCT'
                | 'VIEW_PRODUCT'
                | 'CREATE_PRODUCT'
                | 'UPDATE_PRODUCT'
                | 'DELETE_PRODUCT'
                | 'RESTORE_PRODUCT'
                | 'BULK_DELETE_PRODUCT'
                | 'BULK_RESTORE_PRODUCT'
                | 'VIEW_ANY_ZONE'
                | 'VIEW_ZONE'
                | 'CREATE_ZONE'
                | 'UPDATE_ZONE'
                | 'DELETE_ZONE'
                | 'RESTORE_ZONE'
                | 'BULK_DELETE_ZONE'
                | 'BULK_RESTORE_ZONE'
                | 'VIEW_ANY_CLAIM_STATU'
                | 'VIEW_CLAIM_STATU'
                | 'CREATE_CLAIM_STATU'
                | 'UPDATE_CLAIM_STATU'
                | 'DELETE_CLAIM_STATU'
                | 'RESTORE_CLAIM_STATU'
                | 'BULK_DELETE_CLAIM_STATU'
                | 'BULK_RESTORE_CLAIM_STATU'
                | 'VIEW_ANY_EMAIL_DATA'
                | 'VIEW_EMAIL_DATA'
                | 'CREATE_EMAIL_DATA'
                | 'UPDATE_EMAIL_DATA'
                | 'DELETE_EMAIL_DATA'
                | 'RESTORE_EMAIL_DATA'
                | 'BULK_DELETE_EMAIL_DATA'
                | 'BULK_RESTORE_EMAIL_DATA'
                | 'VIEW_ANY_CATEGORY_PRODUCT'
                | 'VIEW_CATEGORY_PRODUCT'
                | 'CREATE_CATEGORY_PRODUCT'
                | 'UPDATE_CATEGORY_PRODUCT'
                | 'DELETE_CATEGORY_PRODUCT'
                | 'RESTORE_CATEGORY_PRODUCT'
                | 'BULK_DELETE_CATEGORY_PRODUCT'
                | 'BULK_RESTORE_CATEGORY_PRODUCT'
                | 'VIEW_ANY_PROJECT_TYPE'
                | 'VIEW_PROJECT_TYPE'
                | 'CREATE_PROJECT_TYPE'
                | 'UPDATE_PROJECT_TYPE'
                | 'DELETE_PROJECT_TYPE'
                | 'RESTORE_PROJECT_TYPE'
                | 'BULK_DELETE_PROJECT_TYPE'
                | 'BULK_RESTORE_PROJECT_TYPE'
                | 'VIEW_ANY_PORTFOLIO'
                | 'VIEW_PORTFOLIO'
                | 'CREATE_PORTFOLIO'
                | 'UPDATE_PORTFOLIO'
                | 'DELETE_PORTFOLIO'
                | 'RESTORE_PORTFOLIO'
                | 'BULK_DELETE_PORTFOLIO'
                | 'BULK_RESTORE_PORTFOLIO'
                | 'VIEW_ANY_DOCUMENT_TEMPLATE'
                | 'VIEW_DOCUMENT_TEMPLATE'
                | 'CREATE_DOCUMENT_TEMPLATE'
                | 'UPDATE_DOCUMENT_TEMPLATE'
                | 'DELETE_DOCUMENT_TEMPLATE'
                | 'RESTORE_DOCUMENT_TEMPLATE'
                | 'BULK_DELETE_DOCUMENT_TEMPLATE'
                | 'BULK_RESTORE_DOCUMENT_TEMPLATE'
                | 'EXPORT_DOCUMENT_TEMPLATE'
                | 'VIEW_ANY_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'VIEW_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'CREATE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'UPDATE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'DELETE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'RESTORE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'BULK_DELETE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'BULK_RESTORE_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'EXPORT_DOCUMENT_TEMPLATE_ALLIANCE'
                | 'VIEW_ANY_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'VIEW_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'CREATE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'UPDATE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'DELETE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'RESTORE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'BULK_DELETE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'BULK_RESTORE_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'EXPORT_DOCUMENT_TEMPLATE_ADJUSTER'
                | 'VIEW_ANY_ESX_FILE'
                | 'VIEW_ESX_FILE'
                | 'CREATE_ESX_FILE'
                | 'UPDATE_ESX_FILE'
                | 'DELETE_ESX_FILE'
                | 'RESTORE_ESX_FILE'
                | 'BULK_DELETE_ESX_FILE'
                | 'BULK_RESTORE_ESX_FILE'
                | 'EXPORT_ESX_FILE'
                | 'ASSIGN_ESX_FILE'
                | 'MANAGE_ALL_ESX_FILE'
                | 'VIEW_ANY_TAX_DOCUMENT'
                | 'VIEW_TAX_DOCUMENT'
                | 'CREATE_TAX_DOCUMENT'
                | 'UPDATE_TAX_DOCUMENT'
                | 'DELETE_TAX_DOCUMENT'
                | 'DOWNLOAD_TAX_DOCUMENT'
                | 'VIEW_TAX_ID_TAX_DOCUMENT'
                | 'SIGN_TAX_DOCUMENT'
                | 'VIEW_ANY_CUSTOMER'
                | 'VIEW_CUSTOMER'
                | 'CREATE_CUSTOMER'
                | 'UPDATE_CUSTOMER'
                | 'DELETE_CUSTOMER'
                | 'RESTORE_CUSTOMER'
                | 'BULK_DELETE_CUSTOMER'
                | 'BULK_RESTORE_CUSTOMER'
                | 'EXPORT_CUSTOMER'
                | 'VIEW_ANY_PROPERTY'
                | 'VIEW_PROPERTY'
                | 'CREATE_PROPERTY'
                | 'UPDATE_PROPERTY'
                | 'DELETE_PROPERTY'
                | 'RESTORE_PROPERTY'
                | 'BULK_DELETE_PROPERTY'
                | 'BULK_RESTORE_PROPERTY'
                | 'EXPORT_PROPERTY'
                | 'VIEW_ANY_ESTIMATE'
                | 'VIEW_ESTIMATE'
                | 'CREATE_ESTIMATE'
                | 'UPDATE_ESTIMATE'
                | 'DELETE_ESTIMATE'
                | 'RESTORE_ESTIMATE'
                | 'BULK_DELETE_ESTIMATE'
                | 'BULK_RESTORE_ESTIMATE'
                | 'EXPORT_ESTIMATE'
                | 'APPROVE_ESTIMATE'
                | 'VIEW_ANY_INVOICE'
                | 'VIEW_INVOICE'
                | 'CREATE_INVOICE'
                | 'UPDATE_INVOICE'
                | 'DELETE_INVOICE'
                | 'RESTORE_INVOICE'
                | 'BULK_DELETE_INVOICE'
                | 'BULK_RESTORE_INVOICE'
                | 'EXPORT_INVOICE'
                | 'VIEW_SCOPE_SHEET'
                | 'CREATE_SCOPE_SHEET'
                | 'UPDATE_SCOPE_SHEET'
                | 'DELETE_SCOPE_SHEET'
                | 'VIEW_ANY_CLAIM'
                | 'VIEW_CLAIM'
                | 'CREATE_CLAIM'
                | 'UPDATE_CLAIM'
                | 'DELETE_CLAIM'
                | 'RESTORE_CLAIM'
                | 'BULK_DELETE_CLAIM'
                | 'BULK_RESTORE_CLAIM'
                | 'EXPORT_CLAIM'
                | 'MANAGE_ALL_CLAIM';
            export type Role = 'SUPER_ADMIN' | 'ADMIN' | 'PUBLIC_ADJUSTER';
            export type Severity = 'low' | 'medium' | 'high';
        }
    }
    namespace Infrastructure {
        namespace Resilience {
            namespace CircuitBreaker {
                export type CircuitBreakerState = 'closed' | 'open' | 'half_open';
            }
        }
    }
}
declare namespace Spatie {
    namespace LaravelData {
        export type CursorPaginatedDataCollection<TKey, TValue> = Illuminate.CursorPaginator<
            TKey,
            TValue
        >;
        export type PaginatedDataCollection<TKey, TValue> = Illuminate.LengthAwarePaginator<
            TKey,
            TValue
        >;
    }
}

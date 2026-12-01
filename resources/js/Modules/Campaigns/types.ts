/**
 * Campaign Studio view types.
 *
 * The campaign/scene/asset/task read models are plain PHP readonly classes, so
 * their wire shape is camelCase (unlike the Spatie `Data` DTOs, which are
 * snake_case). The estimate IS a `Data` class and stays snake_case.
 */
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

export type CampaignRow = {
    uuid: string;
    status: CampaignStatus;
    topic: string;
    brief: string | null;
    service: string | null;
    offer: string | null;
    additionalInstructions: string | null;
    aspectRatio: string;
    targetDuration: number;
    voiceId: string | null;
    headline: string | null;
    primaryText: string | null;
    description: string | null;
    callToAction: string | null;
    hashtags: string[] | null;
    leadFormQuestions: string[] | null;
    funnelStage: string | null;
    platform: string | null;
    adFormat: string | null;
    language: string | null;
    provider: string | null;
    scriptVersion: number;
    approvedScriptVersion: number | null;
    approvedStoryboardVersion: number | null;
    approvedAt: string | null;
    videoApprovedAt: string | null;
    scheduledAt: string | null;
    estimatedCostMinor: number;
    spentCostMinor: number;
    qualityWarning: boolean;
    qualityWarningMessage: string | null;
    overallScoreAvg: number | null;
    coverImageUrl: string | null;
    creatorName: string | null;
    createdAt: string | null;
    deletedAt: string | null;
};

export type CampaignAsset = {
    uuid: string;
    type: 'image' | 'voiceover' | 'video' | 'thumbnail' | 'final_video' | 'subtitles';
    status: 'pending' | 'generating' | 'ready' | 'failed';
    mime: string | null;
    bytes: number;
    durationMs: number | null;
    createdAt: string | null;
};

export type CampaignScene = {
    uuid: string;
    campaignUuid: string;
    sceneNumber: number;
    startTime: number;
    endTime: number;
    duration: number;
    voiceover: string;
    visualDescription: string;
    imagePrompt: string;
    videoPrompt: string;
    onScreenText: string | null;
    transition: string | null;
    status:
        | 'pending'
        | 'image_ready'
        | 'voiceover_ready'
        | 'video_generating'
        | 'video_ready'
        | 'failed';
    image: CampaignAsset | null;
    voiceoverAsset: CampaignAsset | null;
    video: CampaignAsset | null;
};

export type CampaignTask = {
    uuid: string;
    sceneUuid: string | null;
    type: string;
    status: string;
    progress: number;
    attempts: number;
    costMinor: number;
    createdAt: string | null;
};

export type CampaignStudioCan = {
    edit: boolean;
    approve: boolean;
    assets: boolean;
    video: boolean;
    assemble: boolean;
    publish: boolean;
};

export type CampaignStudioProps = {
    campaign: CampaignRow;
    scenes: CampaignScene[];
    assets: CampaignAsset[];
    tasks: CampaignTask[];
    estimate: Modules.Campaigns.Data.VideoEstimateData;
    can: CampaignStudioCan;
};

export type CampaignIndexRow = Pick<
    CampaignRow,
    | 'uuid'
    | 'status'
    | 'topic'
    | 'headline'
    | 'funnelStage'
    | 'platform'
    | 'overallScoreAvg'
    | 'qualityWarning'
    | 'coverImageUrl'
    | 'creatorName'
    | 'createdAt'
    | 'deletedAt'
>;

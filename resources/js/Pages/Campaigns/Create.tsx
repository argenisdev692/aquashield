import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Sparkles } from 'lucide-react';
import { useState } from 'react';
import {
    AppButton,
    FormErrorSummary,
    SelectField,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AppLayout from '@/Layouts/AppLayout';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { useNavigationGuard } from '@/lib/leave-guard';
import { BRIEF_PRESETS, presetById, type BriefPreset } from '@/Modules/Campaigns/briefPresets';
import { campaignBriefSchema, type CampaignBriefForm } from '@/Modules/Campaigns/schemas/campaign';

const goalOptions = [
    { label: 'Awareness', value: 'awareness' },
    { label: 'Engagement', value: 'engagement' },
    { label: 'Lead generation', value: 'leads' },
    { label: 'Conversions', value: 'sales' },
    { label: 'Retention / retargeting', value: 'retention' },
];

const voiceOptions = [
    { label: 'Professional', value: 'professional' },
    { label: 'Conversational', value: 'conversational' },
    { label: 'Trendy', value: 'trendy' },
    { label: 'Inspirational', value: 'inspirational' },
    { label: 'Humorous', value: 'humorous' },
];

const stageOptions = [
    { label: 'TOFU — awareness', value: 'tofu' },
    { label: 'MOFU — consideration', value: 'mofu' },
    { label: 'BOFU — conversion', value: 'bofu' },
    { label: 'Loyalty — retention', value: 'loyalty' },
];

const languageOptions = [
    { label: 'Español (LatAm neutro)', value: 'es' },
    { label: 'English', value: 'en' },
    { label: 'Português (Portugal)', value: 'pt-PT' },
];

const platformOptions = [
    { label: 'Facebook + Instagram', value: 'both' },
    { label: 'Instagram', value: 'instagram' },
    { label: 'Facebook', value: 'facebook' },
];

const formatOptions = [
    { label: 'Reel / Short (9:16)', value: 'reel' },
    { label: 'Story (9:16)', value: 'story' },
    { label: 'Feed', value: 'feed' },
    { label: 'Carousel', value: 'carousel' },
    { label: 'Lead form', value: 'lead_form' },
];

const aspectOptions = [
    { label: '9:16 — vertical', value: '9:16' },
    { label: '1:1 — square', value: '1:1' },
    { label: '16:9 — landscape', value: '16:9' },
];

const durationOptions = [
    { label: '15 seconds', value: 15 },
    { label: '30 seconds', value: 30 },
    { label: '60 seconds', value: 60 },
];

const providerOptions = [
    { label: 'OpenAI', value: 'openai' },
    { label: 'Anthropic', value: 'anthropic' },
    { label: 'Gemini', value: 'gemini' },
];

const initial: CampaignBriefForm = {
    topic: 'Storm and hail damage — Houston',
    brief: presetById('option-1').brief,
    service: 'Roof repair, water damage restoration and mold remediation',
    offer: 'Free inspection',
    audience: 'Homeowners in Houston and surrounding areas',
    additional_instructions: '',
    business_goal: 'awareness',
    brand_voice: 'professional',
    funnel_stage: 'tofu',
    language: 'es',
    platform: 'both',
    ad_format: 'reel',
    aspect_ratio: '9:16',
    target_duration: 30,
    provider: 'openai',
};

const goalForPreset = (preset: BriefPreset): CampaignBriefForm['business_goal'] => {
    if (preset.id === 'option-2') {
        return 'sales';
    }

    if (preset.id === 'option-3') {
        return 'leads';
    }

    return 'awareness';
};

export default function CampaignsCreate() {
    const [presetId, setPresetId] = useState<BriefPreset['id']>('option-1');
    const form = useZodForm({ initial, schema: campaignBriefSchema });
    const guard = useNavigationGuard(form.form.isDirty);
    useUnsavedChangesWarning(form.form.isDirty);

    const applyPreset = (value: string | null): void => {
        const next = (value ?? 'new') as BriefPreset['id'];

        if (!BRIEF_PRESETS.some((preset) => preset.id === next)) {
            return;
        }

        setPresetId(next);

        const preset = presetById(next);

        form.setFields({
            brief: preset.brief,
            funnel_stage: preset.stage,
            business_goal: goalForPreset(preset),
        });
    };

    return (
        <AppLayout
            title="New AI campaign"
            subtitle="Write the brief, choose the market and let the AI draft the script and storyboard."
            actions={
                <Button
                    render={<Link href="/campaigns" />}
                    nativeButton={false}
                    variant="outline"
                    size="header"
                >
                    <ArrowLeft aria-hidden="true" className="size-4" />
                    Back to campaigns
                </Button>
            }
        >
            <Head title="New campaign" />

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Sparkles aria-hidden="true" className="size-4 text-aq-accent" />
                            Campaign brief
                        </CardTitle>
                        <CardDescription>
                            The AI writes the script and storyboard, then waits for your approval
                            before any paid image, voice or video generation.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            noValidate
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.submit(() => form.form.post('/campaigns'));
                            }}
                            className="flex flex-col gap-4"
                        >
                            <FormErrorSummary
                                errors={form.errors}
                                submitAttempts={form.submitAttempts}
                            />

                            <SelectField
                                label="Brief preset"
                                name="preset"
                                value={presetId}
                                onChange={applyPreset}
                                options={BRIEF_PRESETS.map((preset) => ({
                                    label: preset.label,
                                    value: preset.id,
                                }))}
                                hint="Selecting a preset replaces the brief, objective and funnel stage. The brief text stays in the ad language; you can still edit every field."
                            />

                            <TextField
                                label="Campaign name"
                                name="topic"
                                value={form.form.data.topic}
                                onChange={(value) => form.setField('topic', value)}
                                onBlur={() => form.touch('topic')}
                                error={form.errors.topic}
                                required
                                maxLength={255}
                            />

                            <TextareaField
                                label="Brief"
                                name="brief"
                                value={form.form.data.brief}
                                onChange={(value) => form.setField('brief', value)}
                                onBlur={() => form.touch('brief')}
                                error={form.errors.brief}
                                hint="The offer, the market and the promise. The AI uses this as the source of truth."
                                required
                                rows={8}
                                maxLength={5000}
                            />

                            <div className="grid gap-4 sm:grid-cols-2">
                                <TextField
                                    label="Service / product"
                                    name="service"
                                    value={form.form.data.service}
                                    onChange={(value) => form.setField('service', value)}
                                    error={form.errors.service}
                                    maxLength={255}
                                />
                                <TextField
                                    label="Offer"
                                    name="offer"
                                    value={form.form.data.offer}
                                    onChange={(value) => form.setField('offer', value)}
                                    error={form.errors.offer}
                                    maxLength={255}
                                />
                            </div>

                            <TextField
                                label="Target audience"
                                name="audience"
                                value={form.form.data.audience}
                                onChange={(value) => form.setField('audience', value)}
                                error={form.errors.audience}
                                maxLength={255}
                            />

                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label="Objective"
                                    name="business_goal"
                                    value={form.form.data.business_goal}
                                    onChange={(value) =>
                                        form.setField(
                                            'business_goal',
                                            (value ??
                                                'awareness') as CampaignBriefForm['business_goal'],
                                        )
                                    }
                                    options={goalOptions}
                                    required
                                />
                                <SelectField
                                    label="Funnel stage"
                                    name="funnel_stage"
                                    value={form.form.data.funnel_stage}
                                    onChange={(value) =>
                                        form.setField(
                                            'funnel_stage',
                                            (value ?? 'tofu') as CampaignBriefForm['funnel_stage'],
                                        )
                                    }
                                    options={stageOptions}
                                    required
                                />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label="Tone"
                                    name="brand_voice"
                                    value={form.form.data.brand_voice}
                                    onChange={(value) =>
                                        form.setField(
                                            'brand_voice',
                                            (value ??
                                                'professional') as CampaignBriefForm['brand_voice'],
                                        )
                                    }
                                    options={voiceOptions}
                                    required
                                />
                                <SelectField
                                    label="Language"
                                    name="language"
                                    value={form.form.data.language}
                                    onChange={(value) =>
                                        form.setField(
                                            'language',
                                            (value ?? 'es') as CampaignBriefForm['language'],
                                        )
                                    }
                                    options={languageOptions}
                                    required
                                />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label="Platform"
                                    name="platform"
                                    value={form.form.data.platform}
                                    onChange={(value) =>
                                        form.setField(
                                            'platform',
                                            (value ?? 'both') as CampaignBriefForm['platform'],
                                        )
                                    }
                                    options={platformOptions}
                                    required
                                />
                                <SelectField
                                    label="Format"
                                    name="ad_format"
                                    value={form.form.data.ad_format}
                                    onChange={(value) =>
                                        form.setField(
                                            'ad_format',
                                            (value ?? 'reel') as CampaignBriefForm['ad_format'],
                                        )
                                    }
                                    options={formatOptions}
                                    required
                                />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <SelectField
                                    label="Aspect ratio"
                                    name="aspect_ratio"
                                    value={form.form.data.aspect_ratio}
                                    onChange={(value) =>
                                        form.setField(
                                            'aspect_ratio',
                                            (value ?? '9:16') as CampaignBriefForm['aspect_ratio'],
                                        )
                                    }
                                    options={aspectOptions}
                                    required
                                />
                                <SelectField
                                    label="Duration"
                                    name="target_duration"
                                    value={String(form.form.data.target_duration)}
                                    onChange={(value) =>
                                        form.setField('target_duration', Number(value ?? 30))
                                    }
                                    options={durationOptions}
                                    required
                                />
                                <SelectField
                                    label="Writing model"
                                    name="provider"
                                    value={form.form.data.provider}
                                    onChange={(value) =>
                                        form.setField(
                                            'provider',
                                            (value ?? 'openai') as CampaignBriefForm['provider'],
                                        )
                                    }
                                    options={providerOptions}
                                    required
                                />
                            </div>

                            <TextareaField
                                label="Additional instructions"
                                name="additional_instructions"
                                value={form.form.data.additional_instructions}
                                onChange={(value) =>
                                    form.setField('additional_instructions', value)
                                }
                                error={form.errors.additional_instructions}
                                hint="Anything the AI must respect: proof points, words to avoid, local references."
                                rows={4}
                                maxLength={2000}
                            />

                            <div className="flex justify-end">
                                <AppButton type="submit" loading={form.form.processing} shine>
                                    Generate script & storyboard
                                </AppButton>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="h-fit">
                    <CardHeader>
                        <CardTitle>What happens next</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4 text-sm text-surface-600 dark:text-surface-300">
                        <p>
                            <strong className="text-surface-900 dark:text-surface-0">
                                1. Script draft.
                            </strong>{' '}
                            The AI writes the hook, narration, scene timeline, image prompts and
                            video prompts.
                        </p>
                        <p>
                            <strong className="text-surface-900 dark:text-surface-0">
                                2. Your approval.
                            </strong>{' '}
                            The script call is billed when generation starts. No image, voice or
                            video work runs until you click “Approve script & storyboard”. You can
                            edit every scene first.
                        </p>
                        <p>
                            <strong className="text-surface-900 dark:text-surface-0">
                                3. Assets.
                            </strong>{' '}
                            Images and voiceover are generated per scene, and only after that
                            approval.
                        </p>
                        <p>
                            <strong className="text-surface-900 dark:text-surface-0">
                                4. Video.
                            </strong>{' '}
                            A second confirmation shows the model, resolution, duration and
                            estimated cost before Kling is called.
                        </p>
                    </CardContent>
                </Card>
            </div>

            <UnsavedChangesDialog guard={guard} />
        </AppLayout>
    );
}

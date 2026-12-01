import { router } from '@inertiajs/react';
import { Sparkles, Wand2 } from 'lucide-react';
import { useEffect, type Ref } from 'react';
import { FormErrorSummary, SelectField, TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useZodForm } from '@/lib/forms';
import { HttpRequestError } from '@/lib/http';
import type { SocialMediaStudioController } from '@/Modules/SocialMedia/hooks/useSocialMediaStudio';
import {
    aiTopicsInitial,
    aiTopicsSchema,
    businessGoalOptions,
    languageOptions,
    providerOptions,
} from '@/Modules/SocialMedia/schemas/socialMedia';

interface IdeaGeneratorProps {
    studio: SocialMediaStudioController;
    onDirtyChange: (source: string, dirty: boolean) => void;
    /** Lets the empty idea bank scroll back to the generator it points at. */
    containerRef?: Ref<HTMLDivElement>;
}

/**
 * The studio's first step: one grounded batch of ten ideas.
 *
 * It is a whole task, not a field group, so it owns its own form state and
 * reports only a dirty flag upward. The batch is persisted server-side; the
 * page re-reads the `ideas` prop instead of duplicating the list client-side.
 */
export default function IdeaGenerator({ studio, onDirtyChange, containerRef }: IdeaGeneratorProps) {
    const aiForm = useZodForm({ initial: aiTopicsInitial, schema: aiTopicsSchema });

    useEffect(() => {
        onDirtyChange('generator', aiForm.form.isDirty);
    }, [aiForm.form.isDirty, onDirtyChange]);

    useEffect(() => () => onDirtyChange('generator', false), [onDirtyChange]);

    const suggest = (): void => {
        aiForm.submit(() =>
            studio.suggest.mutate(aiForm.form.data, {
                onSuccess: () => router.reload({ only: ['ideas'] }),
                onError: (error) => {
                    if (!(error instanceof HttpRequestError)) {
                        return;
                    }

                    for (const [field, message] of Object.entries(error.fieldErrors)) {
                        if (Object.hasOwn(aiForm.form.data, field)) {
                            aiForm.form.setError(field as keyof typeof aiForm.form.data, message);
                        }
                    }
                },
            }),
        );
    };

    const suggestError =
        studio.suggest.error instanceof HttpRequestError &&
        Object.keys(studio.suggest.error.fieldErrors).length > 0
            ? null
            : studio.suggest.error;

    return (
        <Card ref={containerRef} className="[--card-spacing:--spacing(6)]">
            <CardHeader>
                <CardTitle role="heading" aria-level={2} className="flex items-center gap-2">
                    <Sparkles className="size-4 text-aq-accent" aria-hidden="true" />
                    AI Idea Generator
                </CardTitle>
                <CardDescription>
                    Grounded in your company profile and current research. Each batch lands in your
                    idea bank.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        suggest();
                    }}
                    className="flex flex-col gap-4"
                >
                    <FormErrorSummary
                        errors={aiForm.errors}
                        submitAttempts={aiForm.submitAttempts}
                    />

                    {suggestError !== null ? (
                        <p
                            role="alert"
                            className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                        >
                            {suggestError.message}
                        </p>
                    ) : null}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <SelectField
                            label="Provider"
                            name="provider"
                            value={aiForm.form.data.provider}
                            onChange={(value) => aiForm.setField('provider', value ?? 'openai')}
                            options={providerOptions.map((option) => ({ ...option }))}
                            required
                        />
                        <SelectField
                            label="Language"
                            name="language"
                            value={aiForm.form.data.language}
                            onChange={(value) => aiForm.setField('language', value ?? 'en')}
                            options={languageOptions.map((option) => ({ ...option }))}
                            required
                        />
                    </div>

                    <TextField
                        label="Niche (optional)"
                        name="niche"
                        value={aiForm.form.data.niche}
                        onChange={(value) => aiForm.setField('niche', value)}
                        onBlur={() => aiForm.touch('niche')}
                        error={aiForm.errors.niche}
                        placeholder="Roofing, water mitigation, mold remediation…"
                        maxLength={255}
                    />

                    <TextField
                        label="Audience (optional)"
                        name="audience"
                        value={aiForm.form.data.audience}
                        onChange={(value) => aiForm.setField('audience', value)}
                        onBlur={() => aiForm.touch('audience')}
                        error={aiForm.errors.audience}
                        placeholder="Homeowners in Houston"
                        maxLength={255}
                    />

                    <SelectField
                        label="Business goal"
                        name="business_goal"
                        value={aiForm.form.data.business_goal}
                        onChange={(value) => aiForm.setField('business_goal', value ?? 'awareness')}
                        options={businessGoalOptions.map((option) => ({ ...option }))}
                        hint="Sets the angle every idea in the batch optimises for."
                        required
                    />

                    <Button type="submit" disabled={studio.suggest.isPending} className="w-full">
                        <Wand2 className="size-4" aria-hidden="true" />
                        {studio.suggest.isPending ? 'Researching…' : 'Generate 10 ideas'}
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps, ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SocialMediaCreate from './Create';

const { pageProps, studio, guard, formState, router } = vi.hoisted(() => {
    const ideas = [
        {
            uuid: '018f0000-0000-7000-8000-000000000011',
            niche: 'Roofing',
            title: 'First idea',
            angle: 'Prevention',
            hook: 'Hook one',
            key_trend: 'Storms',
            audience: 'Homeowners',
            platform: 'linkedin',
            funnel_stage: 'tofu',
            business_goal: 'awareness',
            source: 'manual',
            created_at: '2026-11-30T12:00:00+00:00',
            updated_at: '2026-11-30T12:00:00+00:00',
        },
        {
            uuid: '018f0000-0000-7000-8000-000000000012',
            niche: 'Roofing',
            title: 'Second idea',
            angle: 'Repair',
            hook: 'Hook two',
            key_trend: 'Storms',
            audience: 'Homeowners',
            platform: 'twitter',
            funnel_stage: 'mofu',
            business_goal: 'leads',
            source: 'manual',
            created_at: '2026-11-30T12:00:00+00:00',
            updated_at: '2026-11-30T12:00:00+00:00',
        },
    ];

    return {
        pageProps: {
            ideas,
            canCreateIdea: true,
            canUpdateIdea: true,
            canDeleteIdea: true,
        },
        studio: {
            suggest: {
                isPending: false,
                error: null,
                mutate: vi.fn<(input: unknown, options?: unknown) => void>(),
                reset: vi.fn<() => void>(),
            },
            start: {
                isPending: false,
                error: null,
                variables: undefined,
                mutate: vi.fn<(input: unknown, options?: unknown) => void>(),
                reset: vi.fn<() => void>(),
            },
            generation: {
                data: undefined as
                    Modules.SocialMedia.Application.DTOs.SocialMediaContentData | undefined,
                isError: false,
                error: null,
                refetch: vi.fn<() => Promise<unknown>>(),
            },
            isGenerating: false,
            reset: vi.fn<() => void>(),
        },
        guard: {
            pendingUrl: null,
            confirmLeave: vi.fn<() => void>(),
            cancelLeave: vi.fn<() => void>(),
        },
        formState: { isDirty: false },
        router: {
            post: vi.fn<(url: string, data: unknown, options: unknown) => void>(),
            delete: vi.fn<(url: string, options: unknown) => void>(),
            reload: vi.fn<(options: unknown) => void>(),
        },
    };
});

const readyGeneration = {
    uuid: '018f0000-0000-7000-8000-000000000099',
    status: 'ready',
    topic: 'Second idea',
    quality_warning_message: null,
} as unknown as Modules.SocialMedia.Application.DTOs.SocialMediaContentData;

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }: ComponentProps<'a'>) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router,
    usePage: () => ({ props: pageProps, url: '/social-media/create' }),
}));

vi.mock('@/Layouts/AppLayout', () => ({
    default: ({ children }: { title: string; children?: ReactNode }) => <main>{children}</main>,
}));

vi.mock('@/lib/leave-guard', () => ({ useNavigationGuard: () => guard }));

vi.mock('@/Modules/SocialMedia/hooks/useSocialMediaStudio', () => ({
    useSocialMediaStudio: () => studio,
}));

vi.mock('@/lib/forms', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@/lib/forms')>();

    return {
        ...actual,
        useUnsavedChangesWarning: vi.fn<() => void>(),
        useZodForm: (options: { initial: Record<string, unknown> }) => ({
            form: {
                data: options.initial,
                isDirty: formState.isDirty,
                processing: false,
                post: vi.fn<() => void>(),
                put: vi.fn<() => void>(),
                reset: vi.fn<() => void>(),
                clearErrors: vi.fn<() => void>(),
                setData: vi.fn<() => void>(),
                setDefaults: vi.fn<() => void>(),
                transform: vi.fn<() => void>(),
                setError: vi.fn<() => void>(),
            },
            errors: {},
            fieldError: () => undefined,
            submitAttempts: 0,
            submit: (action: () => void) => action(),
            touch: vi.fn<() => void>(),
            setField: vi.fn<() => void>(),
        }),
    };
});

vi.mock('@/Components/DataTable', () => ({
    CrudDialog: ({ open, children }: { open: boolean; children?: ReactNode }) =>
        open ? <div role="dialog">{children}</div> : null,
}));

vi.mock('@/Components/DataTable/CrudDialog', () => ({
    default: ({ open, children }: { open: boolean; children?: ReactNode }) =>
        open ? <div role="dialog">{children}</div> : null,
}));

describe('SocialMedia Create', () => {
    beforeEach(() => {
        formState.isDirty = false;
        studio.isGenerating = false;
        studio.generation.data = undefined;
        studio.generation.isError = false;
        studio.generation.error = null;
        window.sessionStorage.clear();
        vi.clearAllMocks();
    });

    afterEach(cleanup);

    it('renders the generator, the idea bank and the selected idea brief', () => {
        render(<SocialMediaCreate />);

        expect(screen.getByText('AI Idea Generator')).toBeTruthy();
        expect(screen.getByText('Idea Bank')).toBeTruthy();
        expect(screen.getByText('First idea')).toBeTruthy();
        expect(screen.getByText('Second idea')).toBeTruthy();
        expect(screen.getByDisplayValue('First idea')).toBeTruthy();
        expect(screen.getByText('Generate content')).toBeTruthy();
    });

    it('opens the manual idea form in a drawer instead of the main column', () => {
        render(<SocialMediaCreate />);

        expect(screen.queryByText('Add an idea manually')).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Add manually' }));

        expect(screen.getByText('Add an idea manually')).toBeTruthy();
    });

    it('shows a guided empty state when the idea bank has no ideas', () => {
        const original = pageProps.ideas;
        pageProps.ideas = [];

        render(<SocialMediaCreate />);

        expect(screen.getByText('Your idea bank is empty')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Generate ideas to get started' })).toBeTruthy();

        pageProps.ideas = original;
    });

    it('restores an active generation and lets the user dismiss it', () => {
        window.sessionStorage.setItem(
            'social-media:generation-idea',
            JSON.stringify({ uuid: pageProps.ideas[1].uuid, title: pageProps.ideas[1].title }),
        );
        studio.generation.data = readyGeneration;

        render(<SocialMediaCreate />);

        expect(screen.getAllByText('ready').length).toBeGreaterThan(0);
        expect(screen.getByRole('button', { name: 'Review package' })).toBeTruthy();

        fireEvent.click(screen.getByRole('button', { name: 'Dismiss' }));

        expect(studio.reset).toHaveBeenCalledTimes(1);
        expect(window.sessionStorage.getItem('social-media:generation-idea')).toBeNull();
    });
});

/**
 * The one navigation model.
 *
 * The desktop rail, the mobile drawer and the ⌘K palette all read from here, so
 * a destination can never exist in one surface and be missing from another. The
 * list is deliberately short: every entry is a real admin destination, and
 * adding a module means adding its route here and nothing else.
 *
 * `anchor` entries are same-page targets, not Inertia visits. They only make
 * sense while the dashboard is mounted, so whoever offers them checks the path.
 */
import type { LucideIcon } from 'lucide-react';
import {
    AtSign,
    Boxes,
    Building2,
    Calculator,
    CalendarClock,
    CalendarDays,
    ChartColumn,
    Contact,
    Database,
    FileArchive,
    FileCheck,
    FileSignature,
    FileText,
    FileUser,
    Film,
    History,
    House,
    Inbox,
    KanbanSquare,
    LayoutDashboard,
    LockKeyhole,
    Settings,
    ShieldCheck,
    Sparkles,
    Tags,
    Users,
    Landmark,
    Handshake,
    Banknote,
    Droplets,
    CloudLightning,
    Wrench,
    Package,
    MapPin,
    Images,
    Hammer,
    Flag,
    ReceiptText,
} from 'lucide-react';

export const DASHBOARD_PATH = '/dashboard';
export const CONTACT_INBOX_PATH = '/contact-supports';

/**
 * The rail's information architecture. Every destination declares its section
 * here, so a new module cannot land in the unlabelled void between groups and
 * the palette keeps the same mental model as the rail.
 */
export type NavSection =
    | 'primary'
    | 'claims'
    | 'sales'
    | 'marketing'
    | 'partners'
    | 'documents'
    | 'setup'
    | 'administration'
    | 'account';

export interface NavItem {
    readonly label: string;
    readonly href: string;
    /** Lucide icon component the row renders. */
    readonly icon: LucideIcon;
    /** Extra words the palette filter should match but the row should not show. */
    readonly keywords: string;
    /** Section heading the rail renders above this destination. */
    readonly section: NavSection;
    /** Permission required to see the destination; omitted for every-user rows. */
    readonly permission?: string;
    /** Non-permission capability (a Gate answer), e.g. staff management. */
    readonly capability?: 'manageStaff' | 'manageAccess';
    /** Same-page target (`#id`) instead of a route visit. */
    readonly anchor?: boolean;
}

export interface NavGroup {
    /** Omitted for the primary group, which needs no heading. */
    readonly label?: string;
    readonly items: readonly NavItem[];
    /** Starts unfolded until the user folds it: the group of the daily work. */
    readonly defaultOpen?: boolean;
}

export const PRIMARY_NAV: readonly NavItem[] = [
    {
        label: 'Dashboard',
        href: DASHBOARD_PATH,
        icon: LayoutDashboard,
        keywords: 'home overview start workspace pipeline crm',
        section: 'primary',
    },
    {
        label: 'Claims',
        href: '/claims',
        icon: FileText,
        keywords: 'claims insurance claim new intake damage policy',
        section: 'claims',
        permission: 'VIEW_ANY_CLAIM',
    },
    {
        label: 'Estimates',
        href: '/estimates',
        icon: Calculator,
        keywords: 'estimates pricing supplement mitigation reconstruction rcv acv approve claim',
        section: 'claims',
        permission: 'VIEW_ANY_ESTIMATE',
    },
    {
        label: 'Invoices',
        href: '/invoices',
        icon: ReceiptText,
        keywords: 'invoices billing balance due paid payment claim',
        section: 'claims',
        permission: 'VIEW_ANY_INVOICE',
    },
    {
        label: 'Customers',
        href: '/customers',
        icon: Contact,
        keywords: 'customers clients homeowners people contacts owners signers email phone',
        section: 'claims',
        permission: 'VIEW_ANY_CUSTOMER',
    },
    {
        label: 'Properties',
        href: '/properties',
        icon: House,
        keywords: 'properties addresses homes houses owners co-owners signers street city zip',
        section: 'claims',
        permission: 'VIEW_ANY_PROPERTY',
    },
    {
        label: 'ESX files',
        href: '/esx-files',
        icon: FileArchive,
        keywords: 'esx files xactimate estimates public adjusters claims upload share download',
        section: 'claims',
        permission: 'VIEW_ANY_ESX_FILE',
    },
    {
        label: 'Leads',
        href: '/leads',
        icon: KanbanSquare,
        keywords: 'leads pipeline kanban board prospects meta ads inspections crud contacts',
        section: 'sales',
        permission: 'VIEW_ANY_LEAD',
    },
    {
        label: 'Appointments',
        href: '/appointments',
        icon: CalendarClock,
        keywords: 'appointments calendar inspections estimates visits schedule reschedule cancel',
        section: 'sales',
        permission: 'VIEW_ANY_APPOINTMENT',
    },
    {
        label: 'Availability',
        href: '/availability',
        icon: CalendarDays,
        keywords:
            'availability days off closures holidays crew schedule weekly hours exceptions blocks',
        section: 'sales',
        permission: 'VIEW_ANY_AVAILABILITY_EXCEPTION',
    },
    {
        label: 'Contact inbox',
        href: CONTACT_INBOX_PATH,
        icon: Inbox,
        keywords: 'contact support messages inbox website form enquiries unread',
        section: 'sales',
        permission: 'VIEW_ANY_CONTACT_SUPPORT',
    },
    {
        label: 'Posts',
        href: '/posts',
        icon: FileText,
        keywords: 'blog posts articles content editorial news drafts publishing',
        section: 'marketing',
        permission: 'VIEW_ANY_POST',
    },
    {
        label: 'Blog categories',
        href: '/blog-categories',
        icon: Tags,
        keywords: 'blog categories content taxonomy slugs articles news',
        section: 'marketing',
        permission: 'VIEW_ANY_BLOG_CATEGORY',
    },
    {
        label: 'Social media',
        href: '/social-media',
        icon: Sparkles,
        keywords: 'social media content ideas niches linkedin instagram tiktok facebook twitter ai',
        section: 'marketing',
        permission: 'VIEW_ANY_SOCIAL_MEDIA',
    },
    {
        label: 'Campaigns',
        href: '/campaigns',
        icon: Film,
        keywords: 'campaigns ai studio video storyboard reels tiktok youtube meta ads marketing',
        section: 'marketing',
        permission: 'VIEW_ANY_CAMPAIGNS',
    },
    {
        label: 'Portfolios',
        href: '/portfolios',
        icon: Images,
        keywords: 'portfolios gallery photos images finished work projects showcase',
        section: 'marketing',
        permission: 'VIEW_ANY_PORTFOLIO',
    },
    {
        label: 'Insurance companies',
        href: '/insurance-companies',
        icon: Building2,
        keywords: 'carrier insurer insurance companies claim',
        section: 'partners',
        permission: 'VIEW_ANY_INSURANCE_COMPANY',
    },
    {
        label: 'Public companies',
        href: '/public-companies',
        icon: Landmark,
        keywords: 'public adjuster company companies',
        section: 'partners',
        permission: 'VIEW_ANY_PUBLIC_COMPANY',
    },
    {
        label: 'Mortgage companies',
        href: '/mortgage-companies',
        icon: Banknote,
        keywords: 'mortgage lender bank servicer',
        section: 'partners',
        permission: 'VIEW_ANY_MORTGAGE_COMPANY',
    },
    {
        label: 'Alliance companies',
        href: '/alliance-companies',
        icon: Handshake,
        keywords: 'alliance partner companies',
        section: 'partners',
        permission: 'VIEW_ANY_ALLIANCE_COMPANY',
    },
    {
        label: 'Document templates',
        href: '/document-templates',
        icon: FileSignature,
        keywords: 'document templates agreement contract pdf docx html forms w-9 company',
        section: 'documents',
        permission: 'VIEW_ANY_DOCUMENT_TEMPLATE',
    },
    {
        label: 'Alliance document templates',
        href: '/document-template-alliances',
        icon: FileCheck,
        keywords: 'alliance document templates agreement partner company pdf docx html',
        section: 'documents',
        permission: 'VIEW_ANY_DOCUMENT_TEMPLATE_ALLIANCE',
    },
    {
        label: 'Adjuster document templates',
        href: '/document-template-adjusters',
        icon: FileUser,
        keywords: 'adjuster document templates public adjuster agreement pdf docx html',
        section: 'documents',
        permission: 'VIEW_ANY_DOCUMENT_TEMPLATE_ADJUSTER',
    },
    {
        label: 'Tax documents',
        href: '/tax-documents',
        icon: ReceiptText,
        keywords: 'tax documents w-9 w9 form irs taxpayer tin ein ssn vendor payee 1099',
        section: 'documents',
        permission: 'VIEW_ANY_TAX_DOCUMENT',
    },
    {
        label: 'Claim statuses',
        href: '/claim-statuses',
        icon: Flag,
        keywords: 'claim statuses status stages workflow colors',
        section: 'setup',
        permission: 'VIEW_ANY_CLAIM_STATU',
    },
    {
        label: 'Damage types',
        href: '/type-damages',
        icon: Droplets,
        keywords: 'damage types severity water roof',
        section: 'setup',
        permission: 'VIEW_ANY_TYPE_DAMAGE',
    },
    {
        label: 'Causes of loss',
        href: '/cause-of-losses',
        icon: CloudLightning,
        keywords: 'cause of loss peril storm severity',
        section: 'setup',
        permission: 'VIEW_ANY_CAUSE_OF_LOSS',
    },
    {
        label: 'Zones',
        href: '/zones',
        icon: MapPin,
        keywords: 'zones areas rooms interior exterior roof property',
        section: 'setup',
        permission: 'VIEW_ANY_ZONE',
    },
    {
        label: 'Products',
        href: '/products',
        icon: Package,
        keywords: 'products price list items units estimate materials equipment services',
        section: 'setup',
        permission: 'VIEW_ANY_PRODUCT',
    },
    {
        label: 'Product categories',
        href: '/category-products',
        icon: Boxes,
        keywords: 'product categories groups price list classification',
        section: 'setup',
        permission: 'VIEW_ANY_CATEGORY_PRODUCT',
    },
    {
        label: 'Service categories',
        href: '/service-categories',
        icon: Wrench,
        keywords: 'service categories type',
        section: 'setup',
        permission: 'VIEW_ANY_SERVICE_CATEGORY',
    },
    {
        label: 'Project types',
        href: '/project-types',
        icon: Hammer,
        keywords: 'project types jobs work kinds service category portfolio',
        section: 'setup',
        permission: 'VIEW_ANY_PROJECT_TYPE',
    },
    {
        label: 'Company',
        href: '/company-data/edit',
        icon: Building2,
        keywords: 'company profile settings branding contact address billing bank socials',
        section: 'administration',
        permission: 'VIEW_COMPANY_DATA',
    },
    {
        label: 'Email data',
        href: '/email-data',
        icon: AtSign,
        keywords: 'email data addresses mailboxes company contact',
        section: 'administration',
        permission: 'VIEW_ANY_EMAIL_DATA',
    },
    {
        label: 'Users',
        href: '/users',
        icon: Users,
        keywords: 'users team staff people accounts access roles permissions invitations',
        section: 'administration',
        capability: 'manageStaff',
    },
    {
        label: 'Roles',
        href: '/roles',
        icon: ShieldCheck,
        keywords: 'roles rbac access control permission matrix catalogue grants',
        section: 'administration',
        capability: 'manageAccess',
        permission: 'VIEW_ANY_ROLE',
    },
    {
        label: 'Permissions',
        href: '/permissions',
        icon: LockKeyhole,
        keywords: 'permissions capabilities catalogue access control system custom groups',
        section: 'administration',
        capability: 'manageAccess',
        permission: 'VIEW_ANY_PERMISSION',
    },
    {
        label: 'Backups',
        href: '/backups',
        icon: Database,
        keywords: 'backups database dumps archives restore download retention quarantine',
        section: 'administration',
        permission: 'VIEW_ANY_BACKUPS',
    },
    {
        label: 'Activity log',
        href: '/activity',
        icon: History,
        keywords: 'audit activity log history events security trail',
        section: 'administration',
        permission: 'VIEW_ANY_ACTIVITY_LOGS',
    },
];

/**
 * The account destination. It is not a rail row: the avatar block at the foot of
 * the rail opens it, and the command palette lists it. No permission: every
 * signed-in user owns their account.
 */
export const SETTINGS_NAV: NavItem = {
    label: 'Settings',
    href: '/settings/profile',
    icon: Settings,
    keywords: 'settings profile account security password passkey two-factor preferences',
    section: 'account',
};

/**
 * The rail's section order, grouped by the job at hand. Labels are rendered
 * uppercase by the row component, so the source keeps normal sentence case.
 *
 * The primary group carries no label on purpose: Dashboard is a standalone row
 * at the top of the rail. A section with no label renders no heading and
 * therefore no disclosure arrow.
 */
const NAV_SECTIONS: readonly {
    key: Exclude<NavSection, 'account'>;
    label?: string;
    defaultOpen?: boolean;
}[] = [
    { key: 'primary' },
    { key: 'claims', label: 'Claims', defaultOpen: true },
    { key: 'sales', label: 'Sales' },
    { key: 'marketing', label: 'Marketing' },
    { key: 'partners', label: 'Partners' },
    { key: 'documents', label: 'Documents' },
    { key: 'setup', label: 'Setup' },
    { key: 'administration', label: 'Administration' },
];

export interface NavCapabilities {
    readonly manageStaff: boolean;
    readonly manageAccess: boolean;
}

export const visiblePrimaryNav = (
    permissions: readonly string[],
    capabilities: NavCapabilities = { manageStaff: false, manageAccess: false },
): readonly NavItem[] => {
    const granted = new Set(permissions);

    return PRIMARY_NAV.filter((item) => {
        if (item.capability === 'manageStaff' && !capabilities.manageStaff) {
            return false;
        }

        if (item.capability === 'manageAccess' && !capabilities.manageAccess) {
            return false;
        }

        return item.permission === undefined || granted.has(item.permission);
    });
};

/**
 * The dashboard's real section ids. `Dashboard.tsx` owns the markup; these hrefs
 * are the scrolling contract between that page and the shell.
 */
export const DASHBOARD_SECTIONS: readonly NavItem[] = [
    {
        label: 'Key metrics',
        href: '#kpis',
        icon: ChartColumn,
        keywords: 'kpi leads open pipeline value won response time',
        section: 'primary',
        anchor: true,
    },
    {
        label: 'Pipeline',
        href: '#pipeline',
        icon: KanbanSquare,
        keywords: 'kanban stages deals board drag calendar month appointments',
        section: 'primary',
        anchor: true,
    },
];

/**
 * The permitted destinations, split into the rail's real sections. A section
 * with nothing visible is dropped rather than rendered as an empty heading.
 */
export const groupedPrimaryNav = (
    permissions: readonly string[],
    capabilities: NavCapabilities = { manageStaff: false, manageAccess: false },
): readonly NavGroup[] => {
    const visible = visiblePrimaryNav(permissions, capabilities);

    return NAV_SECTIONS.map(({ key, label, defaultOpen }) => ({
        label,
        defaultOpen,
        items: visible.filter((item) => item.section === key),
    })).filter((group) => group.items.length > 0);
};

/** `/dashboard` and everything beneath it, never a prefix of another path. */
export const isActivePath = (currentPath: string, href: string): boolean =>
    !href.startsWith('#') && (currentPath === href || currentPath.startsWith(`${href}/`));

export const sectionId = (href: string): string => href.replace(/^#/, '');

/**
 * Scrolls to a section with the offset the sections already declare via
 * `scroll-mt-24`, honouring reduced-motion. The palette and the rail share this
 * so the two cannot disagree about motion or target resolution.
 */
export const jumpToSection = (id: string): void => {
    const target = document.getElementById(id);

    if (target === null) {
        return;
    }

    target.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        block: 'start',
    });
};

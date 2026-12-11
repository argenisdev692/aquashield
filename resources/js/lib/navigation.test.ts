import { describe, expect, it } from 'vitest';
import { groupedPrimaryNav, visiblePrimaryNav } from './navigation';

const accessPaths = ['/roles', '/permissions'];

const allPermissions = [
    'VIEW_ANY_LEAD',
    'VIEW_ANY_CONTACT_SUPPORT',
    'VIEW_ANY_APPOINTMENT',
    'VIEW_ANY_AVAILABILITY_EXCEPTION',
    'VIEW_ANY_BLOG_CATEGORY',
    'VIEW_ANY_POST',
    'VIEW_ANY_SOCIAL_MEDIA',
    'VIEW_ANY_CAMPAIGNS',
    'VIEW_COMPANY_DATA',
    'VIEW_ANY_ROLE',
    'VIEW_ANY_PERMISSION',
    'VIEW_ANY_BACKUPS',
    'VIEW_ANY_ACTIVITY_LOGS',
];

const manageBoth = { manageAccess: true, manageStaff: true };

const accessItems = (permissions: string[], manageAccess: boolean) =>
    visiblePrimaryNav(permissions, { manageAccess, manageStaff: false }).filter((item) =>
        accessPaths.includes(item.href),
    );

describe('visiblePrimaryNav access catalogue', () => {
    it('shows Posts only with VIEW_ANY_POST', () => {
        expect(visiblePrimaryNav(['VIEW_ANY_POST']).some((item) => item.href === '/posts')).toBe(
            true,
        );
        expect(
            visiblePrimaryNav(['VIEW_ANY_BLOG_CATEGORY']).some((item) => item.href === '/posts'),
        ).toBe(false);
    });

    it('requires the manage-access capability and the matching view permission', () => {
        expect(accessItems(['VIEW_ANY_ROLE'], true).map((item) => item.href)).toEqual(['/roles']);
        expect(accessItems(['VIEW_ANY_PERMISSION'], true).map((item) => item.href)).toEqual([
            '/permissions',
        ]);
    });

    it('hides both links when the role lacks either the capability or the permission', () => {
        expect(accessItems(['VIEW_ANY_ROLE', 'VIEW_ANY_PERMISSION'], false)).toEqual([]);
        expect(accessItems([], true)).toEqual([]);
    });
});

describe('groupedPrimaryNav', () => {
    it('leads with the unlabelled Dashboard row and folds the work destinations under Workspace', () => {
        const groups = groupedPrimaryNav(allPermissions, manageBoth);

        expect(groups.map((group) => group.label)).toEqual([
            undefined,
            'Workspace',
            'Content',
            'Organization',
            'System',
        ]);
        expect(groups[0].items.map((item) => item.href)).toEqual(['/dashboard']);
        expect(groups[1].items.map((item) => item.href)).toEqual([
            '/leads',
            '/contact-supports',
            '/appointments',
            '/availability',
        ]);
        expect(groups[2].items.map((item) => item.href)).toEqual([
            '/blog-categories',
            '/posts',
            '/social-media',
            '/campaigns',
        ]);
        expect(groups[3].items.map((item) => item.href)).toEqual(['/company-data/edit', '/users']);
        expect(groups[4].items.map((item) => item.href)).toEqual([
            '/roles',
            '/permissions',
            '/backups',
            '/activity',
        ]);
    });

    it('drops an empty section instead of rendering its heading', () => {
        const groups = groupedPrimaryNav([], { manageAccess: false, manageStaff: false });

        expect(groups.map((group) => group.label)).toEqual([undefined]);
        expect(groups[0].items.map((item) => item.href)).toEqual(['/dashboard']);
    });
});

describe('catalog groups', () => {
    const catalogPermissions = [
        'INSURANCE_COMPANY',
        'PUBLIC_COMPANY',
        'ALLIANCE_COMPANY',
        'MORTGAGE_COMPANY',
        'CLAIM_STATU',
        'TYPE_DAMAGE',
        'CAUSE_OF_LOSS',
        'ZONE',
        'PRODUCT',
        'CATEGORY_PRODUCT',
        'SERVICE_CATEGORY',
        'EMAIL_DATA',
    ].map((module) => `VIEW_ANY_${module}`);

    it('splits the catalogs into companies, claim setup and products', () => {
        const groups = groupedPrimaryNav(catalogPermissions).map((group) => [
            group.label,
            group.items.map((item) => item.href),
        ]);

        expect(groups.slice(1)).toEqual([
            [
                'Companies',
                [
                    '/insurance-companies',
                    '/public-companies',
                    '/alliance-companies',
                    '/mortgage-companies',
                ],
            ],
            ['Claim setup', ['/claim-statuses', '/type-damages', '/cause-of-losses', '/zones']],
            ['Products & services', ['/products', '/category-products', '/service-categories']],
            ['Organization', ['/email-data']],
        ]);
    });
});

describe('the rail', () => {
    it('has no Settings row or page anchors: the account block opens settings', () => {
        const hrefs = groupedPrimaryNav(allPermissions, manageBoth).flatMap((group) =>
            group.items.map((item) => item.href),
        );

        expect(hrefs).not.toContain('/settings/profile');
        expect(hrefs.some((href) => href.startsWith('#'))).toBe(false);
    });
});

describe('portfolio destinations', () => {
    const portfolioPaths = ['/project-types', '/portfolios'];
    const portfolioItems = (permissions: string[]) =>
        visiblePrimaryNav(permissions).filter((item) => portfolioPaths.includes(item.href));

    it('shows each link only with its own VIEW_ANY permission', () => {
        expect(portfolioItems(['VIEW_ANY_PORTFOLIO']).map((item) => item.href)).toEqual([
            '/portfolios',
        ]);
        expect(portfolioItems(['VIEW_ANY_PROJECT_TYPE']).map((item) => item.href)).toEqual([
            '/project-types',
        ]);
        expect(portfolioItems(['VIEW_PORTFOLIO', 'CREATE_PROJECT_TYPE'])).toEqual([]);
    });

    it('lists both under Products & services, project types first', () => {
        const groups = groupedPrimaryNav(['VIEW_ANY_PORTFOLIO', 'VIEW_ANY_PROJECT_TYPE']);
        const pricing = groups.find((group) => group.label === 'Products & services');

        expect(pricing?.items.map((item) => item.href)).toEqual(['/project-types', '/portfolios']);
    });
});

describe('document template destinations', () => {
    const templatePaths = [
        '/document-templates',
        '/document-template-alliances',
        '/document-template-adjusters',
    ];
    const templateItems = (permissions: string[]) =>
        visiblePrimaryNav(permissions)
            .filter((item) => templatePaths.includes(item.href))
            .map((item) => item.href);

    it('shows each link only with its own VIEW_ANY permission', () => {
        expect(templateItems(['VIEW_ANY_DOCUMENT_TEMPLATE'])).toEqual(['/document-templates']);
        expect(templateItems(['VIEW_ANY_DOCUMENT_TEMPLATE_ALLIANCE'])).toEqual([
            '/document-template-alliances',
        ]);
        // A public adjuster reads its own document and nothing else.
        expect(templateItems(['VIEW_ANY_DOCUMENT_TEMPLATE_ADJUSTER'])).toEqual([
            '/document-template-adjusters',
        ]);
        expect(
            templateItems(['VIEW_DOCUMENT_TEMPLATE', 'CREATE_DOCUMENT_TEMPLATE_ALLIANCE']),
        ).toEqual([]);
    });

    it('lists them under Organization', () => {
        const groups = groupedPrimaryNav([
            'VIEW_ANY_DOCUMENT_TEMPLATE',
            'VIEW_ANY_DOCUMENT_TEMPLATE_ALLIANCE',
        ]);
        const organization = groups.find((group) => group.label === 'Organization');

        expect(organization?.items.map((item) => item.href)).toEqual([
            '/document-templates',
            '/document-template-alliances',
        ]);
    });
});

describe('tax document destination', () => {
    const taxItems = (permissions: string[]) =>
        visiblePrimaryNav(permissions)
            .filter((item) => item.href === '/tax-documents')
            .map((item) => item.href);

    it('shows the link only with VIEW_ANY_TAX_DOCUMENT, not with the right to see one record', () => {
        expect(taxItems(['VIEW_ANY_TAX_DOCUMENT'])).toEqual(['/tax-documents']);
        expect(taxItems(['VIEW_TAX_DOCUMENT', 'SIGN_TAX_DOCUMENT'])).toEqual([]);
        expect(taxItems([])).toEqual([]);
    });

    it('lists it under Organization', () => {
        const organization = groupedPrimaryNav(['VIEW_ANY_TAX_DOCUMENT']).find(
            (group) => group.label === 'Organization',
        );

        expect(organization?.items.map((item) => item.href)).toEqual(['/tax-documents']);
    });
});

describe('ESX files destination', () => {
    const esxItems = (permissions: string[]) =>
        visiblePrimaryNav(permissions)
            .filter((item) => item.href === '/esx-files')
            .map((item) => item.href);

    it('shows the link only with VIEW_ANY_ESX_FILE', () => {
        expect(esxItems(['VIEW_ANY_ESX_FILE'])).toEqual(['/esx-files']);
        // Any other ESX permission is not a reason to list the screen.
        expect(esxItems(['VIEW_ESX_FILE', 'CREATE_ESX_FILE', 'MANAGE_ALL_ESX_FILE'])).toEqual([]);
    });

    it('lists it under Workspace', () => {
        const workspace = groupedPrimaryNav(['VIEW_ANY_ESX_FILE']).find(
            (group) => group.label === 'Workspace',
        );

        expect(workspace?.items.map((item) => item.href)).toEqual(['/esx-files']);
    });
});

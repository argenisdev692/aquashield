import { Head, Link, usePage } from '@inertiajs/react';
import { Package } from 'lucide-react';
import { buttonVariants } from '@/Components/ui/button';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, CATEGORY_PRODUCTS as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    categoryProduct: Modules.Products.Data.CategoryProductDetailData;
};

export default function CategoryProductsShow({ categoryProduct, ...props }: Props) {
    const { authPermissions } = usePage<{ authPermissions?: string[] }>().props;
    const record = categoryProduct.data;
    const title = catalogName(CATALOG, record);
    // A courtesy: the product list checks the same permission itself.
    const canSeeProducts =
        record.deleted_at === null && (authPermissions ?? []).includes('VIEW_ANY_PRODUCT');

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow
                catalog={CATALOG}
                record={record}
                actions={
                    canSeeProducts ? (
                        // A real link, styled as a button: `Button render` would
                        // announce this navigation as a button.
                        <Link
                            href={`/products?filter%5Bcategory%5D=${record.uuid}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <Package className="size-4" aria-hidden="true" />
                            View products
                        </Link>
                    ) : null
                }
                {...props}
            />
        </AppLayout>
    );
}

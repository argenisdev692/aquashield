<?php

declare(strict_types=1);

namespace Modules\Blog\Support;

use Shared\Domain\Enums\Permission;

/**
 * Readable aliases for the shared permission enum. String values live only in
 * Shared\Domain\Enums\Permission; these aliases keep Blog call sites concise.
 */
final class BlogCategoryPermissions
{
    public const string ViewAny = Permission::ViewAnyBlogCategory->value;

    public const string View = Permission::ViewBlogCategory->value;

    public const string Create = Permission::CreateBlogCategory->value;

    public const string Update = Permission::UpdateBlogCategory->value;

    public const string Delete = Permission::DeleteBlogCategory->value;

    public const string Restore = Permission::RestoreBlogCategory->value;

    public const string BulkDelete = Permission::BulkDeleteBlogCategory->value;

    public const string BulkRestore = Permission::BulkRestoreBlogCategory->value;

    public const string Export = Permission::ExportBlogCategory->value;
}

<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\Portfolios\Actions\AddPortfolioImagesAction;
use Modules\Portfolios\Actions\RemovePortfolioImageAction;
use Modules\Portfolios\Actions\ReorderPortfolioImagesAction;
use Modules\Portfolios\Http\Requests\AddPortfolioImagesRequest;
use Modules\Portfolios\Http\Requests\ReorderPortfolioImagesRequest;

/** Inertia transport for the gallery of a portfolio. Every verb needs `UPDATE_PORTFOLIO`. */
final readonly class PortfolioImageController
{
    public function store(AddPortfolioImagesRequest $request, AddPortfolioImagesAction $add, string $uuid): RedirectResponse
    {
        $add->execute($uuid, $request->uploadedImages());

        return back()->with('status', 'Images added.');
    }

    public function reorder(ReorderPortfolioImagesRequest $request, ReorderPortfolioImagesAction $reorder, string $uuid): RedirectResponse
    {
        $reorder->execute($uuid, $request->order());

        return back()->with('status', 'Images reordered.');
    }

    public function destroy(RemovePortfolioImageAction $remove, string $uuid, string $imageUuid): RedirectResponse
    {
        $remove->execute($uuid, $imageUuid);

        return back()->with('status', 'Image removed.');
    }
}

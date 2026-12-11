<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Policies;

use App\Models\User;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Enums\Permission;

/** Seeing a record, seeing its number and taking its file are separate rights. */
final readonly class W9FormPolicy
{
    public function view(User $user, W9Form $form): bool
    {
        return $user->can(Permission::ViewTaxDocument->value);
    }

    public function update(User $user, W9Form $form): bool
    {
        return $form->status === W9Status::Draft && $user->can(Permission::UpdateTaxDocument->value);
    }

    public function delete(User $user, W9Form $form): bool
    {
        return $form->status === W9Status::Draft && $user->can(Permission::DeleteTaxDocument->value);
    }

    /**
     * Filing a form its payee signed on paper. The file prints the number, so
     * the right to take it is needed too. A scan closes the draft and replaces
     * the form in force, so for the company it takes the right to sign for it:
     * filing is not a way around that.
     */
    public function fileSignedCopy(User $user, W9Form $form): bool
    {
        return $this->update($user, $form)
            && $this->download($user, $form)
            && ($form->payee->kind !== PayeeKind::Company || $user->can(Permission::SignTaxDocument->value));
    }

    /**
     * Signing on screen certifies under penalties of perjury for the company. It
     * takes its own right, and no role may do it for a vendor or an individual.
     */
    public function signOnScreen(User $user, W9Form $form): bool
    {
        return $form->status === W9Status::Draft
            && $form->payee->kind === PayeeKind::Company
            && $user->can(Permission::SignTaxDocument->value)
            && $this->download($user, $form);
    }

    /** The full number, unmasked. */
    public function viewTaxId(User $user, W9Form $form): bool
    {
        return $user->can(Permission::ViewTaxIdTaxDocument->value);
    }

    /**
     * A completed form prints the full number. AquaShield's own is what it sends
     * to insurers; anyone else's also needs the right to see the number.
     */
    public function download(User $user, W9Form $form): bool
    {
        return $user->can(Permission::DownloadTaxDocument->value)
            && ($form->payee->kind === PayeeKind::Company || $this->viewTaxId($user, $form));
    }
}

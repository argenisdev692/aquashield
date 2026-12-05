/**
 * CrudDialog — small confirmation dialog for table actions.
 */
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';

interface CrudDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    children: React.ReactNode;
    confirmLabel?: string;
    onConfirm?: () => void;
    loading?: boolean;
    confirmDisabled?: boolean;
    /** Hides the confirm control for a dialog that has already succeeded. */
    confirmHidden?: boolean;
    /** Dismissal copy; `Close` once the action can no longer be re-run. */
    cancelLabel?: string;
    confirmVariant?: 'default' | 'destructive';
    /**
     * A failed action, rendered inside the dialog. The page-level alert sits
     * behind the modal overlay, so a message about the record being confirmed
     * has to live here to be seen while the dialog is still open.
     */
    error?: React.ReactNode;
    /**
     * Where focus goes on close. Defaults to the opener; pass a ref when the
     * confirmed action removes the opener from the page.
     */
    finalFocus?: React.ComponentProps<typeof DialogContent>['finalFocus'];
}

export default function CrudDialog({
    open,
    onOpenChange,
    title,
    description,
    children,
    confirmLabel = 'Save',
    onConfirm,
    loading = false,
    confirmDisabled = false,
    confirmHidden = false,
    cancelLabel = 'Cancel',
    confirmVariant = 'default',
    error,
    finalFocus,
}: CrudDialogProps) {
    /*
     * A dialog that can be dismissed mid-request turns a later 422 (an
     * assigned role/permission cannot be deleted) into a message nobody sees,
     * because the page clears the target and the error on close.
     */
    const handleOpenChange = (next: boolean): void => {
        if (loading && !next) {
            return;
        }

        onOpenChange(next);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-md" finalFocus={finalFocus}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                {error ? (
                    <p
                        role="alert"
                        className="mt-4 rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                    >
                        {error}
                    </p>
                ) : null}
                <div className="py-4">{children}</div>
                <div className="flex justify-end gap-2 pt-4">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => handleOpenChange(false)}
                        disabled={loading}
                    >
                        {cancelLabel}
                    </Button>
                    {confirmHidden ? null : (
                        <Button
                            type="button"
                            variant={confirmVariant}
                            onClick={onConfirm}
                            disabled={loading || confirmDisabled}
                        >
                            {confirmLabel}
                        </Button>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

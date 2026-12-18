/** Says that some of the form's lists did not load, and asks for them again. */
import { FormAlert } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';

export default function CatalogAlert({
    catalogs,
}: {
    catalogs: ReadonlyArray<{ failed: boolean; retry: () => void }>;
}) {
    const failed = catalogs.filter((catalog) => catalog.failed);

    if (failed.length === 0) {
        return null;
    }

    return (
        <>
            <FormAlert message="Some lists could not be loaded." />
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => failed.forEach((catalog) => catalog.retry())}
                >
                    Try again
                </Button>
            </div>
        </>
    );
}

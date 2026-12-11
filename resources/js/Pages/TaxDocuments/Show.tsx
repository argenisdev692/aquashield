import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FilePlus2, Pencil } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AppLayout from '@/Layouts/AppLayout';
import { formatIsoDate } from '@/lib/date';
import W9StatusTag from '@/Modules/TaxDocuments/components/W9StatusTag';
import W9Summary from '@/Modules/TaxDocuments/components/W9Summary';
import {
    newDraftUrl,
    PAYEE_KIND_LABEL,
    TAX_DOCUMENTS_PATH,
    type Payee,
    type W9Abilities,
} from '@/Modules/TaxDocuments/definitions';
import FormHistory from './components/FormHistory';
import RenamePayeeDialog from './components/RenamePayeeDialog';

interface ShowProps {
    payee: Payee;
    abilities: W9Abilities[];
    canCreateDraft: boolean;
    canRename: boolean;
    /** The zone the server counts the date of a scan in. */
    formTimezone: string;
}

export default function TaxDocumentsShow({
    payee,
    abilities,
    canCreateDraft,
    canRename,
    formTimezone,
}: ShowProps) {
    const [renameOpen, setRenameOpen] = useState(false);
    const [renameKey, setRenameKey] = useState(0);
    const current = payee.current_form;

    return (
        <AppLayout
            title={payee.display_name}
            subtitle={`${PAYEE_KIND_LABEL[payee.kind]} · W-9 history`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        render={<Link href={TAX_DOCUMENTS_PATH} />}
                        nativeButton={false}
                        variant="outline"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Tax documents
                    </Button>
                    {canRename ? (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setRenameKey((key) => key + 1);
                                setRenameOpen(true);
                            }}
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Rename
                        </Button>
                    ) : null}
                    {canCreateDraft ? (
                        <Button
                            render={<Link href={newDraftUrl(payee.uuid)} />}
                            nativeButton={false}
                        >
                            <FilePlus2 className="size-4" aria-hidden="true" />
                            {current === null ? 'Start a W-9' : 'Start a new version'}
                        </Button>
                    ) : null}
                </div>
            }
        >
            <Head title={payee.display_name} />

            <div className="flex flex-col gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            Form in force
                            {current === null ? null : <W9StatusTag status={current.status} />}
                        </CardTitle>
                        <CardDescription>
                            {current === null
                                ? 'No signed W-9 yet. Nothing can be sent to a requester until one is signed.'
                                : `Version ${current.version}, signed ${formatIsoDate(current.signed_on)}${
                                      current.signed_by_name === null
                                          ? ''
                                          : ` by ${current.signed_by_name}`
                                  }.`}
                        </CardDescription>
                    </CardHeader>
                    {current === null ? null : (
                        <CardContent>
                            <W9Summary form={current} />
                        </CardContent>
                    )}
                </Card>

                <FormHistory forms={payee.forms} abilities={abilities} timeZone={formTimezone} />
            </div>

            {canRename ? (
                <RenamePayeeDialog
                    key={renameKey}
                    open={renameOpen}
                    onOpenChange={setRenameOpen}
                    payee={payee}
                />
            ) : null}
        </AppLayout>
    );
}

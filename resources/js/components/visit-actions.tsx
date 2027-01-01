import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Action = 'plate' | 'close' | 'cancel';

const copy: Record<Action, { title: string; button: string; description: string }> = {
    plate: { title: 'Correct the plate', button: 'Save plate', description: 'Use this when the plate was read or typed wrong.' },
    close: {
        title: 'Close with no charge',
        button: 'Close visit',
        description: 'Use this when the vehicle has left but nobody recorded its exit. No fee is taken, and this cannot be undone.',
    },
    cancel: {
        title: 'Cancel this visit',
        button: 'Cancel visit',
        description: 'Use this when the entry was a mistake and the vehicle never parked. This cannot be undone.',
    },
};

/** What an admin can do to a visit. Every action needs a reason, which is kept with the change. */
export function VisitActions({ visit }: { visit: { id: string; plate: string; status: string } }) {
    const [action, setAction] = useState<Action>('plate');
    const [open, setOpen] = useState(false);
    const { data, setData, patch, processing, errors, clearErrors } = useForm({ plate: visit.plate, reason: '' });

    const start = (next: Action) => {
        setAction(next);
        setData({ plate: visit.plate, reason: '' });
        clearErrors();
        setOpen(true);
    };

    return (
        <>
            <Button variant="outline" onClick={() => start('plate')}>
                Correct plate
            </Button>
            {visit.status === 'inside' && (
                <>
                    <Button variant="outline" onClick={() => start('close')}>
                        Close with no charge
                    </Button>
                    <Button variant="outline" onClick={() => start('cancel')}>
                        Cancel visit
                    </Button>
                </>
            )}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogTitle>{copy[action].title}</DialogTitle>
                    <DialogDescription>{copy[action].description}</DialogDescription>
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            patch(route(`visits.${action}`, visit.id), { preserveScroll: true, onSuccess: () => setOpen(false) });
                        }}
                    >
                        {action === 'plate' && (
                            <FormField id="new_plate" label="Plate" error={errors.plate}>
                                <Input
                                    id="new_plate"
                                    required
                                    maxLength={20}
                                    className="uppercase"
                                    value={data.plate}
                                    onChange={(e) => setData('plate', e.target.value)}
                                />
                            </FormField>
                        )}
                        <FormField id="reason" label="Reason" error={errors.reason}>
                            <Input id="reason" required maxLength={200} value={data.reason} onChange={(e) => setData('reason', e.target.value)} />
                        </FormField>
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Go back
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant={action === 'plate' ? 'default' : 'destructive'}
                                disabled={processing || !data.reason.trim()}
                            >
                                {copy[action].button}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

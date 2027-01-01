import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Branch = { id: number; name: string };

/** Copies every rate from another branch into the one on screen. */
export function CopyRates({ branch, branches, onCopied }: { branch: Branch; branches: Branch[]; onCopied: () => void }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ from: '' });

    const change = (next: boolean) => {
        setOpen(next);
        reset();
        clearErrors();
    };

    return (
        <Dialog open={open} onOpenChange={change}>
            <DialogTrigger asChild>
                <Button variant="outline">Copy rates</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Copy rates to {branch.name}</DialogTitle>
                <DialogDescription>
                    Replaces the rate of each vehicle type with the same name, and adds types {branch.name} doesn't have. Its other types stay as they
                    are. Cars already inside keep the old rate.
                </DialogDescription>
                <form
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        post(route('rates.copy', branch.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                change(false);
                                onCopied();
                            },
                        });
                    }}
                >
                    <FormField id="copy_from" label="Copy from" error={errors.from}>
                        <select
                            id="copy_from"
                            required
                            className="border-input bg-background focus-visible:ring-ring h-9 rounded-md border px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:outline-none"
                            value={data.from}
                            onChange={(e) => setData('from', e.target.value)}
                        >
                            <option value="">Pick a branch</option>
                            {branches
                                .filter((b) => b.id !== branch.id)
                                .map((b) => (
                                    <option key={b.id} value={b.id}>
                                        {b.name}
                                    </option>
                                ))}
                        </select>
                    </FormField>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button type="submit" disabled={processing || !data.from}>
                            Copy rates
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

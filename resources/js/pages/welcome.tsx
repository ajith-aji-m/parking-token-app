import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="Welcome" />
            <div className="bg-background flex min-h-svh flex-col">
                <header className="bg-brand-teal text-white">
                    <div className="mx-auto flex max-w-5xl items-center justify-between px-6 py-4">
                        <div className="flex items-center gap-2 font-semibold">
                            <span className="bg-brand-yellow flex size-8 items-center justify-center rounded-md text-[hsl(175,60%,12%)]">
                                <AppLogoIcon className="size-5 fill-current" />
                            </span>
                            Parking Token
                        </div>
                        <Link href={route('login')} className="text-sm hover:underline">
                            Sign in
                        </Link>
                    </div>
                </header>
                <main className="mx-auto flex max-w-5xl flex-1 flex-col justify-center gap-6 px-6 py-16">
                    <h1 className="max-w-2xl text-4xl font-semibold tracking-tight">Replace the parking notebook with a phone.</h1>
                    <p className="text-muted-foreground max-w-xl text-lg">
                        Scan the plate, give a token, work out the fee at exit, and see every branch, attendant and rupee from one dashboard.
                    </p>
                    <div className="flex gap-3">
                        <Button size="lg" asChild>
                            <Link href={route('register')}>Create admin account</Link>
                        </Button>
                        <Button size="lg" variant="outline" asChild>
                            <Link href={route('login')}>Sign in</Link>
                        </Button>
                    </div>
                </main>
            </div>
        </>
    );
}

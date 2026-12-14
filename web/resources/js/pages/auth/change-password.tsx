import { Form, Head, Link, router } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Auth/ForcedPasswordChangeController';
import LoginField from '@/components/auth/login-field';
import { GREEN } from '@/components/reports/colors';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

export default function ChangePassword() {
    return (
        <>
            <Head title="Change password" />

            <Form
                {...update.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <LoginField
                            label="New password"
                            name="password"
                            type="password"
                            autoComplete="new-password"
                            required
                            autoFocus
                            error={errors.password}
                        />
                        <LoginField
                            label="Confirm password"
                            name="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            required
                            error={errors.password_confirmation}
                        />

                        <Button
                            type="submit"
                            className="mt-6 h-14 w-full rounded-2xl text-2xl font-bold text-white shadow-md hover:brightness-95"
                            style={{ backgroundColor: GREEN }}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Save New Password
                        </Button>
                    </>
                )}
            </Form>

            <Link
                href={logout()}
                as="button"
                onClick={() => router.flushAll()}
                className="mx-auto mt-5 block text-base text-neutral-500 hover:text-black hover:underline"
            >
                Log out
            </Link>
        </>
    );
}

ChangePassword.layout = {
    title: 'Change Password',
    description:
        'You are using a temporary password. Choose a new one to continue.',
};

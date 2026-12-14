import { Form, Head, usePage } from '@inertiajs/react';
import LoginField from '@/components/auth/login-field';
import { GREEN } from '@/components/reports/colors';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    const { errors: pageErrors } = usePage<{
        errors: Record<string, string>;
    }>().props;

    return (
        <>
            <Head title="Log in" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <LoginField
                            label="Username"
                            name="username"
                            autoComplete="username"
                            autoCapitalize="none"
                            spellCheck={false}
                            required
                            autoFocus
                            error={errors.username ?? pageErrors.username}
                        />
                        <LoginField
                            label="Password"
                            name="password"
                            type="password"
                            autoComplete="current-password"
                            required
                            error={errors.password}
                        />

                        <Button
                            type="submit"
                            className="mt-6 h-14 w-full rounded-2xl text-2xl font-bold text-white shadow-md hover:brightness-95"
                            style={{ backgroundColor: GREEN }}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Log In
                        </Button>
                    </>
                )}
            </Form>

            {status && (
                <p className="mt-4 text-center text-sm font-medium text-green-600">
                    {status}
                </p>
            )}
        </>
    );
}

Login.layout = {
    title: 'Log in to your account',
    description: 'Enter your username and password below to log in',
};

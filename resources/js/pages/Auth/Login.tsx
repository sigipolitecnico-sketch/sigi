import { SigiButton, SigiInput } from '@/components/sigi';
import { useAppearance } from '@/hooks/use-appearance';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Moon, Sun } from 'lucide-react';
import { FormEventHandler } from 'react';

export default function Login() {
    const { appearance, toggleAppearance } = useAppearance();

    const { data, setData, post, processing, errors, reset } = useForm({
        usuario: '',
        password: '',
    });

    const enviarFormulario: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login.store'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <>
            <Head title="Iniciar sesión" />

            <div className="bg-shell text-ink flex min-h-screen flex-col justify-between px-4 py-6">
                <div className="flex justify-end">
                    <button
                        type="button"
                        onClick={toggleAppearance}
                        className="border-line bg-surface text-mute hover:bg-tint hover:text-ink inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-[12px] font-medium transition-colors"
                    >
                        {appearance === 'dark' ? <Sun size={14} /> : <Moon size={14} />}
                        <span>{appearance === 'dark' ? 'Claro' : 'Oscuro'}</span>
                    </button>
                </div>

                <main className="mx-auto flex w-full max-w-[380px] flex-col items-center">
                    <div className="mb-6 flex items-center gap-2">
                        <Building2 size={20} strokeWidth={1.65} className="text-ink" />
                        <span className="text-ink text-[15.5px] font-semibold tracking-tight">SIGI Politécnico</span>
                    </div>

                    <div className="border-line bg-surface w-full rounded-xl border p-6 sm:p-7">
                        <header className="space-y-1 text-center">
                            <h1 className="text-ink text-[19px] font-semibold tracking-tight">Iniciar sesión</h1>
                            <p className="text-mute text-[13px]">I.E. Rafael Santiago Loayza Guevara</p>
                        </header>

                        <form onSubmit={enviarFormulario} className="mt-6 space-y-4" noValidate>
                            <SigiInput
                                label="Usuario"
                                name="usuario"
                                type="text"
                                autoComplete="username"
                                autoFocus
                                value={data.usuario}
                                onChange={(e) => setData('usuario', e.target.value)}
                                error={errors.usuario}
                                placeholder="Nombre de usuario"
                            />

                            <SigiInput
                                label="Contraseña"
                                name="password"
                                type="password"
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                error={errors.password}
                                placeholder="••••••••"
                            />

                            <div className="pt-1">
                                <SigiButton type="submit" variant="primary" loading={processing} className="w-full py-2.5">
                                    {processing ? 'Ingresando…' : 'Continuar'}
                                </SigiButton>
                            </div>
                        </form>
                    </div>

                    <p className="text-mute mt-5 text-center text-[12px]">Acceso exclusivo para personal autorizado · Arequipa</p>
                </main>

                <div />
            </div>
        </>
    );
}

import React, { useState } from 'react';
import { useForm, Head, Link } from '@inertiajs/react';
import { Lock, Mail, Eye, EyeOff } from 'lucide-react';
import Button from '@/Shared/Button';
import { asset, toUrl } from '@/utils/asset';

export default function Login() {
  const [showPassword, setShowPassword] = useState(false);

  const { data, setData, post, processing, errors } = useForm({
    correo: '',
    password: '',
    remember: false,
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    post(toUrl('/login'));
  };

  return (
    <div className="min-h-screen bg-[var(--bg-body)] flex flex-col justify-center items-center p-4">
      <Head title="CRM EDUCATIVO" />

      {/* Tarjeta de Login */}
      <div className="w-full max-w-md bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
        {/* Cabecera Corporativa UNEXO con Azul Noche y Acento Cyan */}
        <div className="bg-gradient-to-r from-[#071828] to-[#0a2540] p-7 text-white text-center relative overflow-hidden">
          <div className="flex justify-center mb-3">
            <img
              src={asset('/images/unexo4.jpeg')}
              alt="Logo UNEXO"
              className="h-16 w-auto rounded-xl object-contain shadow-md"
            />
          </div>
          <h1 className="text-2xl font-extrabold tracking-tight">UNEXO CRM</h1>
          <p className="text-xs text-cyan-300 font-medium mt-1 tracking-wide">
            Plataforma de Admisiones y Trazabilidad Académica
          </p>
        </div>

        {/* Formulario */}
        <form onSubmit={handleSubmit} className="p-6 sm:p-8 space-y-5">

          {/* Campo Correo */}
          <div>
            <label className="block text-xs font-bold uppercase tracking-wider text-[var(--text-heading)] mb-1">
              Correo Electrónico
            </label>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[var(--color-secondary)]">
                <Mail size={18} />
              </div>
              <input
                type="email"
                value={data.correo}
                onChange={(e) => setData('correo', e.target.value)}
                placeholder="ejemplo@crm.bo"
                required
                className={`w-full pl-10 pr-3 py-2 text-sm bg-[var(--bg-surface)] border rounded-[var(--radius-sm)] focus:outline-none transition-all ${
                  errors.correo ? 'border-[var(--color-danger)]' : 'border-[var(--border-color-dark)] focus:border-[#7aa5ff] focus:ring-2 focus:ring-[#0051f9]/25'
                }`}
                style={{ minHeight: '40px' }}
              />
            </div>
            {errors.correo && (
              <p className="text-xs text-[var(--color-danger)] mt-1.5 font-medium">{errors.correo}</p>
            )}
          </div>

          {/* Campo Contraseña */}
          <div>
            <label className="block text-xs font-bold uppercase tracking-wider text-[var(--text-heading)] mb-1">
              Contraseña
            </label>
            <div className="relative">
              <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[var(--color-secondary)]">
                <Lock size={18} />
              </div>
              <input
                type={showPassword ? 'text' : 'password'}
                value={data.password}
                onChange={(e) => setData('password', e.target.value)}
                placeholder="••••••••"
                required
                className={`w-full pl-10 pr-10 py-2 text-sm bg-[var(--bg-surface)] border rounded-[var(--radius-sm)] focus:outline-none transition-all ${
                  errors.password ? 'border-[var(--color-danger)]' : 'border-[var(--border-color-dark)] focus:border-[#7aa5ff] focus:ring-2 focus:ring-[#0051f9]/25'
                }`}
                style={{ minHeight: '40px' }}
              />
              <button
                type="button"
                onClick={() => setShowPassword(!showPassword)}
                className="absolute inset-y-0 right-0 pr-3 flex items-center text-[var(--color-secondary)] hover:text-[var(--text-heading)]"
              >
                {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
              </button>
            </div>
            {errors.password && (
              <p className="text-xs text-[var(--color-danger)] mt-1.5 font-medium">{errors.password}</p>
            )}
          </div>

          {/* Recordarme y Recuperar Contraseña */}
          <div className="flex items-center justify-between">
            <label className="flex items-center space-x-2 text-xs text-[var(--text-muted)] cursor-pointer">
              <input
                type="checkbox"
                checked={data.remember}
                onChange={(e) => setData('remember', e.target.checked)}
                className="rounded border-[var(--border-color-dark)] text-[var(--color-primary)] focus:ring-[#0051f9]/25"
              />
              <span>Recordar sesión</span>
            </label>

            <Link
              href="/recuperar-password"
              className="text-xs text-blue-600 hover:text-blue-800 dark:text-cyan-400 font-semibold hover:underline"
            >
              ¿Olvidaste tu contraseña?
            </Link>
          </div>

          {/* Botón Submit */}
          <Button
            type="submit"
            disabled={processing}
            className="w-full text-base"
          >
            {processing ? 'Iniciando sesión...' : 'Entrar al CRM'}
          </Button>
        </form>
      </div>
    </div>
  );
}

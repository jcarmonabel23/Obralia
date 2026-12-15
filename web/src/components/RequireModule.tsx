import { Navigate } from 'react-router-dom';
import { useSession } from '@/store/session';
import { OfflineNotice } from '@/pages/MiscPages';

/** Bloquea la ruta si el usuario no tiene acceso al módulo en la empresa activa (la API vuelve a validar). */
export function RequireModule({ code, children }: { code: string; children: React.ReactNode }) {
  const session = useSession((s) => s.session);
  const mod = session?.modules.find((m) => m.code === code);
  if (!session?.permissions[code]) {
    const first = session?.modules.find((m) => m.parentCode && !m.isOffline) ?? session?.modules.find((m) => !m.isOffline && m.code !== code);
    if (code === 'DASHBOARD' && first) return <Navigate to={first.route} replace />;
    return <OfflineNotice title="Sin acceso" message="No tiene permiso para este módulo en la empresa activa. Si lo necesita, pídalo al administrador de la empresa." />;
  }
  if (mod?.isOffline) return <OfflineNotice title={mod.name} message={mod.offlineMessage ?? 'Módulo no disponible por ahora.'} />;
  return <>{children}</>;
}

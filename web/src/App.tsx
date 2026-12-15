import { useEffect } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { Center, Loader } from '@mantine/core';
import { refreshSession } from '@/api/client';
import { useSession } from '@/store/session';
import { AppLayout } from '@/components/AppLayout';
import { RequireModule } from '@/components/RequireModule';
import { LoginPage } from '@/pages/auth/LoginPage';
import { ChangePasswordPage } from '@/pages/auth/ChangePasswordPage';
import { DashboardPage } from '@/pages/DashboardPage';
import { OfflinePage, NotFoundPage } from '@/pages/MiscPages';
import { PriceBooksPage } from '@/pages/prices/PriceBooksPage';
import { InputsPage } from '@/pages/prices/InputsPage';
import { ItemsPage } from '@/pages/prices/ItemsPage';
import { ItemDetailPage } from '@/pages/prices/ItemDetailPage';
import { FamiliesPage } from '@/pages/prices/FamiliesPage';
import { UnitsPage } from '@/pages/prices/UnitsPage';
import { BudgetsPage, ProjectsPage } from '@/pages/projects/ProjectsPage';
import { BudgetPage } from '@/pages/projects/BudgetPage';
import { BudgetItemPage } from '@/pages/projects/BudgetItemPage';
import { ScheduleProjectsPage } from '@/pages/schedule/ScheduleShell';
import { GanttPage } from '@/pages/schedule/GanttPage';
import { CashflowPage } from '@/pages/schedule/CashflowPage';
import { ResourcesPage } from '@/pages/schedule/ResourcesPage';
import { ValProjectsPage } from '@/pages/valuations/ValShell';
import { ValuationsPage } from '@/pages/valuations/ValuationsPage';
import { ValuationPage } from '@/pages/valuations/ValuationPage';
import { AdvancesPage, DeductionsPage } from '@/pages/valuations/TermsPages';
import { MeasurementsPage } from '@/pages/valuations/MeasurementsPage';
import { ChangeOrdersPage } from '@/pages/valuations/ChangeOrdersPage';
import { EscalationsPage } from './pages/valuations/EscalationsPage';
import { EscalationPage } from './pages/valuations/EscalationPage';
import { ClosingPage } from './pages/valuations/ClosingPage';
import { AlertsPage } from './pages/dashboard/AlertsPage';
import { ReportsPage } from './pages/dashboard/ReportsPage';
import { ChangeOrderPage } from '@/pages/valuations/ChangeOrderPage';
import { CompanyProfilePage } from '@/pages/settings/CompanyProfilePage';
import { ParametersPage } from '@/pages/settings/ParametersPage';
import { RatesPage } from '@/pages/settings/RatesPage';
import { UsersPage } from '@/pages/admin/UsersPage';
import { RolesPage } from '@/pages/admin/RolesPage';
import { ModulesPage } from '@/pages/admin/ModulesPage';
import { CompaniesPage } from '@/pages/admin/CompaniesPage';
import { AuditPage } from '@/pages/admin/AuditPage';
import { ProfilePage } from '@/pages/account/ProfilePage';

function Protected({ children }: { children: React.ReactNode }) {
  const session = useSession((s) => s.session);
  const loc = useLocation();
  if (!session) return <Navigate to="/ingresar" replace state={{ from: loc.pathname }} />;
  if (session.user.mustChangePassword && loc.pathname !== '/cambiar-clave') return <Navigate to="/cambiar-clave" replace />;
  return <>{children}</>;
}

const m = (code: string, el: React.ReactNode) => <RequireModule code={code}>{el}</RequireModule>;

export function App() {
  const { ready, setReady } = useSession();
  useEffect(() => {
    // Al abrir la aplicación se intenta recuperar la sesión con la cookie httpOnly de refresh.
    refreshSession().finally(setReady);
  }, [setReady]);

  if (!ready) return <Center h="100vh"><Loader /></Center>;

  return (
    <Routes>
      <Route path="/ingresar" element={<LoginPage />} />
      <Route path="/cambiar-clave" element={<Protected><ChangePasswordPage /></Protected>} />
      <Route element={<Protected><AppLayout /></Protected>}>
        <Route index element={m('DASHBOARD', <DashboardPage />)} />
        <Route path="tablero" element={<Navigate to="/" replace />} />
        <Route path="tablero/alertas" element={m('DSH_ALERTS', <AlertsPage />)} />
        <Route path="tablero/reportes" element={m('DSH_REPORTS', <ReportsPage />)} />
        <Route path="obras/listado" element={m('PRJ_PROJECTS', <ProjectsPage />)} />
        <Route path="obras/presupuestos" element={m('PRJ_BUDGETS', <BudgetsPage />)} />
        <Route path="obras/presupuestos/:id" element={m('PRJ_BUDGETS', <BudgetPage />)} />
        <Route path="obras/presupuestos/:id/partidas/:itemId" element={m('PRJ_BUDGETS', <BudgetItemPage />)} />
        <Route path="obras/mediciones" element={m('PRJ_MEASUREMENTS', <ValProjectsPage module="PRJ_MEASUREMENTS" />)} />
        <Route path="obras/mediciones/:id" element={m('PRJ_MEASUREMENTS', <MeasurementsPage />)} />
        <Route path="valuaciones/listado" element={m('VAL_VALUATIONS', <ValProjectsPage module="VAL_VALUATIONS" />)} />
        <Route path="valuaciones/listado/:id" element={m('VAL_VALUATIONS', <ValuationsPage />)} />
        <Route path="valuaciones/listado/:id/:vid" element={m('VAL_VALUATIONS', <ValuationPage />)} />
        <Route path="valuaciones/anticipos" element={m('VAL_ADVANCES', <ValProjectsPage module="VAL_ADVANCES" />)} />
        <Route path="valuaciones/anticipos/:id" element={m('VAL_ADVANCES', <AdvancesPage />)} />
        <Route path="valuaciones/retenciones" element={m('VAL_DEDUCTIONS', <ValProjectsPage module="VAL_DEDUCTIONS" />)} />
        <Route path="valuaciones/retenciones/:id" element={m('VAL_DEDUCTIONS', <DeductionsPage />)} />
        <Route path="valuaciones/modificaciones" element={m('VAL_CHANGES', <ValProjectsPage module="VAL_CHANGES" />)} />
        <Route path="valuaciones/modificaciones/:id" element={m('VAL_CHANGES', <ChangeOrdersPage />)} />
        <Route path="valuaciones/modificaciones/:id/:cid" element={m('VAL_CHANGES', <ChangeOrderPage />)} />
        <Route path="reconsideraciones/listado" element={m('ESC_ESCALATIONS', <ValProjectsPage module="ESC_ESCALATIONS" />)} />
        <Route path="reconsideraciones/listado/:id" element={m('ESC_ESCALATIONS', <EscalationsPage />)} />
        <Route path="reconsideraciones/listado/:id/:eid" element={m('ESC_ESCALATIONS', <EscalationPage />)} />
        <Route path="cierre/obras" element={m('CLS_CLOSING', <ValProjectsPage module="CLS_CLOSING" />)} />
        <Route path="cierre/obras/:id" element={m('CLS_CLOSING', <ClosingPage />)} />
        <Route path="cronograma/gantt" element={m('SCH_GANTT', <ScheduleProjectsPage module="SCH_GANTT" />)} />
        <Route path="cronograma/gantt/:id" element={m('SCH_GANTT', <GanttPage />)} />
        <Route path="cronograma/desembolsos" element={m('SCH_CASHFLOW', <ScheduleProjectsPage module="SCH_CASHFLOW" />)} />
        <Route path="cronograma/desembolsos/:id" element={m('SCH_CASHFLOW', <CashflowPage />)} />
        <Route path="cronograma/recursos" element={m('SCH_RESOURCES', <ScheduleProjectsPage module="SCH_RESOURCES" />)} />
        <Route path="cronograma/recursos/:id" element={m('SCH_RESOURCES', <ResourcesPage />)} />
        <Route path="precios/bases" element={m('PRC_BOOKS', <PriceBooksPage />)} />
        <Route path="precios/insumos" element={m('PRC_INPUTS', <InputsPage />)} />
        <Route path="precios/partidas" element={m('PRC_ITEMS', <ItemsPage />)} />
        <Route path="precios/partidas/:id" element={m('PRC_ITEMS', <ItemDetailPage />)} />
        <Route path="precios/familias" element={m('PRC_FAMILIES', <FamiliesPage />)} />
        <Route path="precios/unidades" element={m('PRC_UNITS', <UnitsPage />)} />
        <Route path="parametros/empresa" element={m('SET_COMPANY', <CompanyProfilePage />)} />
        <Route path="parametros/generales" element={m('SET_PARAMETERS', <ParametersPage />)} />
        <Route path="parametros/tasas" element={m('SET_CURRENCIES', <RatesPage />)} />
        <Route path="seguridad/usuarios" element={m('ADM_USERS', <UsersPage />)} />
        <Route path="seguridad/roles" element={m('ADM_ROLES', <RolesPage />)} />
        <Route path="seguridad/modulos" element={m('ADM_MODULES', <ModulesPage />)} />
        <Route path="seguridad/empresas" element={m('ADM_COMPANIES', <CompaniesPage />)} />
        <Route path="seguridad/auditoria" element={m('ADM_AUDIT', <AuditPage />)} />
        <Route path="mi-cuenta" element={<ProfilePage />} />
        <Route path="modulo/:code" element={<OfflinePage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Route>
    </Routes>
  );
}

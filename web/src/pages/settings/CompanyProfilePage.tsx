import { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Button, Group, Loader, Paper } from '@mantine/core';
import { ApiError, get, notifyError, notifyOk, put, refreshSession } from '@/api/client';
import { Fields } from '@/components/Fields';
import { PageHeader } from '@/components/PageHeader';
import { useCan, useSession } from '@/store/session';
import { COMPANY_KEYS, companyFields } from './companyFields';

export function CompanyProfilePage() {
  const company = useSession((s) => s.session?.activeCompany?.id);
  const can = useCan();
  const q = useQuery({ queryKey: ['company-profile', company], queryFn: () => get<{ data: Record<string, any> }>('/settings/company') });
  const [v, setV] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (q.data) setV(q.data.data); }, [q.data]);
  const editable = can('SET_COMPANY', 'edit');
  const save = async () => {
    setBusy(true); setErrors({});
    try {
      await put('/settings/company', Object.fromEntries(COMPANY_KEYS.map((k) => [k, v[k] ?? null])));
      notifyOk('Datos de la empresa guardados.');
      await refreshSession();
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); } finally { setBusy(false); }
  };
  if (q.isLoading) return <Loader />;
  return (
    <>
      <PageHeader title="Datos de la empresa" subtitle="Aparecen en presupuestos, valuaciones y reportes." />
      <Paper withBorder p="md" radius="md" maw={900}>
        <fieldset disabled={!editable} style={{ border: 0, padding: 0, margin: 0 }}>
          <Fields fields={companyFields} values={v} errors={errors} onChange={(n, x) => setV((s) => ({ ...s, [n]: x }))} />
        </fieldset>
        {editable && <Group justify="flex-end" mt="md"><Button onClick={save} loading={busy}>Guardar</Button></Group>}
      </Paper>
    </>
  );
}

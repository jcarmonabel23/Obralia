import type { Field } from '@/components/Fields';

export const companyFields: Field[] = [
  { name: 'name', label: 'Nombre comercial', required: true },
  { name: 'legal_name', label: 'Razón social', required: true },
  { name: 'rif', label: 'RIF', required: true, upper: true, placeholder: 'J-12345678-9' },
  { name: 'phone', label: 'Teléfono' },
  { name: 'email', label: 'Correo', type: 'email' },
  { name: 'website', label: 'Sitio web' },
  { name: 'address', label: 'Dirección', type: 'textarea' },
  { name: 'city', label: 'Ciudad' },
  { name: 'state', label: 'Estado' },
  { name: 'legal_rep_name', label: 'Representante legal' },
  { name: 'legal_rep_id', label: 'C.I. del representante' },
  { name: 'civ_number', label: 'Nº CIV' },
  { name: 'rnc_number', label: 'Nº RNC' },
  { name: 'brand_color', label: 'Color de la empresa', type: 'color' },
];
export const COMPANY_KEYS = companyFields.map((f) => f.name);

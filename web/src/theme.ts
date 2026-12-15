import { createTheme, type MantineColorsTuple } from '@mantine/core';

// Paleta ocre / terracota propia de Obralia.
const ocre: MantineColorsTuple = ['#fff4ec', '#ffe6d5', '#fdc9a8', '#fba976', '#f98c4a', '#f7792d', '#ea6a1c', '#c2410c', '#a3370a', '#7c2a08'];
const piedra: MantineColorsTuple = ['#f6f5f3', '#e9e7e3', '#d3cfc8', '#bbb5ab', '#a59d91', '#978e81', '#8f8679', '#7c7366', '#6f665a', '#60574b'];

export const theme = createTheme({
  primaryColor: 'ocre',
  primaryShade: { light: 7, dark: 5 },
  colors: { ocre, piedra },
  defaultRadius: 'md',
  fontFamily: 'Inter, "Segoe UI", system-ui, -apple-system, Roboto, sans-serif',
  headings: { fontFamily: 'Inter, "Segoe UI", system-ui, sans-serif', fontWeight: '650' },
  components: {
    Button: { defaultProps: { radius: 'md' } },
    Table: { defaultProps: { verticalSpacing: 6, horizontalSpacing: 'sm', fz: 'sm' } },
    Modal: { defaultProps: { centered: true, overlayProps: { blur: 2 } } },
    Badge: { defaultProps: { radius: 'sm', variant: 'light' } },
  },
});

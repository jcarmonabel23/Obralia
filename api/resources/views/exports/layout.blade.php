<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
  @page { margin: 34px 34px 44px 34px; }
  body { font-family: Helvetica, sans-serif; font-size: 8.5px; color: #222; }
  h1 { font-size: 13px; text-align: center; margin: 8px 0 8px; text-transform: uppercase; }
  table { width: 100%; border-collapse: collapse; }
  .grid th { background: #f3e3d7; text-align: left; padding: 3px 4px; border: .5px solid #999; font-size: 8px; }
  .grid td { padding: 2.5px 4px; border: .5px solid #bbb; vertical-align: top; }
  .grid tr { page-break-inside: avoid; }
  .r { text-align: right !important; white-space: nowrap; }
  .c { text-align: center; }
  .b td, .b { font-weight: bold; }
  .chapter td { background: #f7f3ee; font-weight: bold; }
  .head td { vertical-align: top; padding: 1px 0; }
  .muted { color: #666; }
  .sign { margin-top: 46px; page-break-inside: avoid; }
  .sign td { width: 33%; text-align: center; padding: 26px 14px 0; vertical-align: top; }
  .sign .line { border-top: .7px solid #333; padding-top: 3px; }
  .break { page-break-after: always; }
</style></head><body>
@yield('content')
</body></html>

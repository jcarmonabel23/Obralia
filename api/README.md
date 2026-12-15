# Obralia API

API REST de Obralia: Laravel 12, PHP 8.4 y PostgreSQL 16. Prefijo `/api/v1`, respuestas JSON.
El arranque, los datos de prueba y las pruebas están en el [README principal](../README.md).

| Carpeta | Qué contiene |
|---|---|
| `app/Services/Apu` | Motor del análisis de precio unitario |
| `app/Services/Projects` | Obras, presupuesto, alcance por obra y exportación a PDF/Excel |
| `app/Services/Rates` | Tasas BCV y paralela |
| `app/Services/Auth` | Tokens, OTP y permisos por empresa |
| `app/Support` | Contexto de la petición y utilidades de PostgreSQL (RLS, auditoría) |

#!/bin/sh
# Prueba end-to-end de la interfaz web y la API contra los contenedores (requiere datos demo: SEED_DEMO=true).
# Uso: docker run --rm --network obralia_app -v "$PWD/scripts:/s:ro" alpine:3.20 sh -c "apk add -q curl jq && sh /s/smoke.sh"
set -u
API="${API:-http://api:8080/api/v1}"
MAIL="${MAIL:-http://mailpit:8025}"
DEMO_PASS="${DEMO_PASS:-Obralia*Demo2026}"
PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); echo "  ok   $1"; }
bad()  { FAIL=$((FAIL+1)); echo "  FAIL $1"; }
check(){ if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (esperado $3, obtuvo $2)"; fi; }

req() { # método ruta token [json] [empresa]  -> imprime "status|body"
  m=$1; p=$2; t=${3:-}; d=${4:-}; c=${5:-}
  set -- -s -o /tmp/body -w '%{http_code}' -X "$m" "$API$p" -H 'Accept: application/json' -H 'Content-Type: application/json'
  [ -n "$t" ] && set -- "$@" -H "Authorization: Bearer $t"
  [ -n "$c" ] && set -- "$@" -H "X-Company-Id: $c"
  [ -n "$d" ] && set -- "$@" -d "$d"
  code=$(curl "$@"); echo "$code"
}
body() { cat /tmp/body; }

otp_for() { # correo -> último código
  sleep 1
  id=$(curl -s "$MAIL/api/v1/search?query=to:$1" | jq -r '.messages[0].ID')
  curl -s "$MAIL/api/v1/message/$id" | jq -r '.Subject' | grep -o '[0-9]\{6\}'
}

login() { # correo clave -> token (y deja /tmp/session)
  s=$(req POST /auth/login "" "{\"email\":\"$1\",\"password\":\"$2\"}")
  [ "$s" = "200" ] || { echo "login $1 -> $s $(body)" >&2; return 1; }
  ch=$(body | jq -r .challenge); code=$(otp_for "$1")
  s=$(req POST /auth/otp/verify "" "{\"challenge\":\"$ch\",\"code\":\"$code\"}")
  [ "$s" = "200" ] || { echo "otp $1 -> $s $(body)" >&2; return 1; }
  cp /tmp/body /tmp/session; jq -r .accessToken /tmp/session
}

echo "== Salud"
check "health" "$(req GET /health)" 200

echo "== Interfaz web"
WEB="${WEB:-${API%/api/v1}}"
hdr() { curl -s -o /dev/null -D - "$WEB$1"; }
code() { curl -s -o /dev/null -w '%{http_code}' "$WEB$1"; }
check "inicio sin sesión -> ingreso" "$(curl -s -o /dev/null -w '%{redirect_url}' "$WEB/" | sed 's#.*/##')" ingresar
check "pantalla de ingreso" "$(code /ingresar)" 200
check "página protegida sin sesión -> 302" "$(code /obras/listado)" 302
hdr /ingresar > /tmp/h
grep -qi '^content-security-policy:.*frame-ancestors' /tmp/h && ok "CSP en la interfaz" || bad "CSP en la interfaz"
grep -qi '^x-frame-options: DENY' /tmp/h && ok "X-Frame-Options" || bad "X-Frame-Options"
grep -qi '^set-cookie:.*httponly' /tmp/h && ok "cookie de sesión httpOnly" || bad "cookie de sesión httpOnly"
CSS=$(curl -s "$WEB/ingresar" | grep -o '/build/assets/[^"]*\.css' | head -1)
check "recursos compilados" "$(code "$CSS")" 200

echo "== Autenticación"
check "sin token -> 401" "$(req GET /auth/me)" 401
check "clave incorrecta -> 401" "$(req POST /auth/login '' "{\"email\":\"consulta@obralia.local\",\"password\":\"mala\"}")" 401
check "código de error genérico" "$(body | jq -r .error.code)" INVALID_CREDENTIALS
s=$(req POST /auth/login "" "{\"email\":\"consulta@obralia.local\",\"password\":\"$DEMO_PASS\"}"); check "login demo -> OTP" "$s" 200
ch=$(body | jq -r .challenge)
check "OTP incorrecto -> 401" "$(req POST /auth/otp/verify '' "{\"challenge\":\"$ch\",\"code\":\"000000\"}")" 401
code=$(otp_for consulta@obralia.local)
check "OTP correcto" "$(req POST /auth/otp/verify '' "{\"challenge\":\"$ch\",\"code\":\"$code\"}")" 200
T=$(body | jq -r .accessToken)
check "consulta ve 3 empresas" "$(body | jq '.companies|length')" 3
check "OTP no reutilizable" "$(req POST /auth/otp/verify '' "{\"challenge\":\"$ch\",\"code\":\"$code\"}")" 401

echo "== Permisos por empresa (residente: solo Lago)"
TR=$(login residente@obralia.local "$DEMO_PASS") || exit 1
check "residente ve 1 empresa" "$(jq '.companies|length' /tmp/session)" 1
check "empresa activa Lago" "$(jq -r .activeCompany.code /tmp/session)" LAGO
LAGO=$(jq -r .activeCompany.id /tmp/session)
check "residente lista insumos" "$(req GET '/prices/inputs?perPage=2' "$TR")" 200
check "residente NO crea insumos" "$(req POST /prices/inputs "$TR" '{"code":"X"}')" 403
check "residente NO ve usuarios" "$(req GET /admin/users "$TR")" 403
AVID=$(req GET /auth/companies "$T" >/dev/null; body | jq -r '.data[]|select(.code=="AVILA")|.id')
check "residente no entra a otra empresa" "$(req POST /auth/switch-company "$TR" "{\"companyId\":\"$AVID\"}")" 403

echo "== Presupuestista: edita en Ávila, no en Lago"
TP=$(login presupuesto@obralia.local "$DEMO_PASS") || exit 1
check "empresa por defecto Ávila" "$(jq -r .activeCompany.code /tmp/session)" AVILA
AV=$(jq -r .activeCompany.id /tmp/session)
OR=$(jq -r '.companies[]|select(.code=="ORINOCO")|.id' /tmp/session)
check "Ávila: PRC_INPUTS add_new" "$(jq -r '.permissions.PRC_INPUTS | index("add_new") != null' /tmp/session)" true
check "Ávila: no SET_CURRENCIES add_new" "$(jq -r '(.permissions.SET_CURRENCIES // []) | index("add_new") == null' /tmp/session)" true
BOOK=$(req GET '/prices/books?all=1' "$TP" "" "$AV" >/dev/null; body | jq -r '.data[]|select(.code=="GENERAL")|.id')
[ -n "$BOOK" ] && ok "base GENERAL visible" || bad "base GENERAL visible"
check "búsqueda dinámica *CEMENTO" "$(req GET "/prices/inputs?q=*CEMENTO&price_book_id=$BOOK&perPage=5" "$TP" "" "$AV")" 200
[ "$(body | jq '.meta.total')" -gt 0 ] && ok "hay insumos con CEMENTO" || bad "hay insumos con CEMENTO"
ITEM=$(req GET "/prices/items?q=*BLOQUE&price_book_id=$BOOK&perPage=1" "$TP" "" "$AV" >/dev/null; body | jq -r '.data[0].id')
check "APU en USD" "$(req GET "/prices/items/$ITEM/apu?currency=USD" "$TP" "" "$AV")" 200
echo "       precio unitario USD: $(body | jq -r .data.unitPrice)"
check "APU en VES (BCV)" "$(req GET "/prices/items/$ITEM/apu?currency=VES&rateType=BCV" "$TP" "" "$AV")" 200
echo "       precio unitario VES: $(body | jq -r .data.unitPrice) (tasa $(body | jq -r .data.rate))"
check "APU con tasa paralela -> 422" "$(req GET "/prices/items/$ITEM/apu?currency=VES&rateType=PARALLEL" "$TP" "" "$AV")" 422
check "cabecera de empresa distinta -> 409" "$(req GET /auth/companies "$TP" "" "$OR")" 409
check "cambiar a Orinoco" "$(req POST /auth/switch-company "$TP" "{\"companyId\":\"$OR\"}" "$AV")" 200
check "Orinoco: base demo con 11 partidas" "$(req GET '/prices/items?perPage=5' "$TP" "" "$OR" >/dev/null; body | jq .meta.total)" 11
check "RLS: id de Ávila no existe en Orinoco" "$(req GET "/prices/items/$ITEM" "$TP" "" "$OR")" 404
CONC=$(req GET '/prices/items?q=CONC' "$TP" "" "$OR" >/dev/null; body | jq -r '.data[0].id')
check "APU concreto Orinoco" "$(req GET "/prices/items/$CONC/apu" "$TP" "" "$OR")" 200
echo "       concreto f'c 210: $(body | jq -r .data.unitPrice) USD/M3, CD $(body | jq -r .data.directCost)"

echo "== Obras y presupuestos"
check "volver a Ávila" "$(req POST /auth/switch-company "$TP" "{\"companyId\":\"$AV\"}" "$OR")" 200
req GET '/projects?q=VIV-001' "$TP" "" "$AV" >/dev/null; PRJ=$(body | jq -r '.data[0].id')
check "presupuesto demo" "$(req GET "/projects/$PRJ/budget" "$TP" "" "$AV")" 200
echo "       total VIV-001: $(body | jq -r .data.totals.total) USD = $(body | jq -r .data.totals.equivalent.total) VES"
check "suma de capítulos = subtotal" "$(body | jq '([.data.chapters[].total|tonumber]|add) - (.data.totals.subtotal|tonumber) | fabs < 0.01')" true
COPY_CODE="SMOKE-$$-$(date +%s)"
check "duplicar obra" "$(req POST "/projects/$PRJ/duplicate" "$TP" "{\"code\":\"$COPY_CODE\",\"name\":\"Copia smoke\"}" "$AV")" 201
CP=$(body | jq -r .data.id)
req GET "/projects/$CP/budget" "$TP" "" "$AV" >/dev/null; IT=$(body | jq -r '[.data.items[]|select(.row_type=="ITEM")][0].id')
GOAL=$(body | jq -r '[.data.items[]|select(.row_type=="ITEM")][0].unit_price|tonumber * 1.1')
check "cambiar cantidad" "$(req PUT "/projects/$CP/budget/items/$IT" "$TP" '{"quantity":1}' "$AV")" 200
check "recálculo inverso" "$(req POST "/projects/$CP/budget/items/$IT/solve" "$TP" "{\"target_price\":$GOAL,\"method\":\"UTILITY\"}" "$AV")" 200
check "explosión de insumos" "$(req GET "/projects/$CP/budget/inputs" "$TP" "" "$AV")" 200
check "PDF del presupuesto" "$(req GET "/projects/$CP/budget/export?doc=budget&format=pdf" "$TP" "" "$AV")" 200
check "Excel de los APU" "$(req GET "/projects/$CP/budget/export?doc=apu&format=xlsx" "$TP" "" "$AV")" 200
echo "== Cronograma (sobre la copia)"
check "programa de la copia" "$(req GET "/schedule/$CP/gantt" "$TP" "" "$AV")" 200
[ "$(body | jq .data.summary.dependencies)" -gt 0 ] && ok "la copia trae las precedencias" || bad "la copia trae las precedencias"
check "fin programado" "$(body | jq -r '.data.summary.finish != null')" true
check "el programa no muestra montos" "$(body | jq '[.data.rows[]|has("total")]|any')" false
IT2=$(body | jq -r '[.data.rows[]|select(.row_type=="ITEM")][1].id')
check "dos cuadrillas" "$(req PUT "/schedule/$CP/tasks/$IT2" "$TP" '{"crews":2}' "$AV")" 200
check "precedencia circular -> 422" "$(req PUT "/schedule/$CP/tasks/$IT" "$TP" "{\"predecessors\":[{\"id\":\"$IT2\",\"type\":\"FS\"}]}" "$AV")" 422
check "línea base" "$(req POST "/schedule/$CP/baselines" "$TP" '{"name":"Smoke"}' "$AV")" 201
BL=$(body | jq -r .data.id)
check "planificador no borra líneas base" "$(req DELETE "/schedule/$CP/baselines/$BL" "$TP" "" "$AV")" 403
check "desembolsos" "$(req GET "/schedule/$CP/cashflow?unit=WEEK" "$TP" "" "$AV")" 200
check "desembolsos suman el subtotal" "$(body | jq '([.data.periods[].amount|tonumber]|add) - (.data.total|tonumber) | fabs < 0.01')" true
check "curva S llega al 100 %" "$(body | jq -r '.data.periods[-1].cumulativePct')" 100.00
check "histograma de recursos" "$(req GET "/schedule/$CP/resources" "$TP" "" "$AV")" 200
check "PDF del programa" "$(req GET "/schedule/$CP/gantt/export?format=pdf" "$TP" "" "$AV")" 200
check "Excel de desembolsos" "$(req GET "/schedule/$CP/cashflow/export?format=xlsx" "$TP" "" "$AV")" 200
check "residente: cronograma solo de su obra" "$(req GET '/schedule/projects?module=SCH_GANTT' "$TR" >/dev/null; body | jq -r '[.data[].code]|join(",")')" LAG-001
check "residente no edita el programa" "$(req POST "/schedule/$(body | jq -r '.data[0].id')/sequence" "$TR" '{"scope":"ALL"}')" 403
echo "== Mediciones y valuaciones"
check "medición en la copia" "$(req POST "/measurements/$CP" "$TP" "{\"budget_item_id\":\"$IT\",\"measured_on\":\"2026-12-01\",\"length\":2,\"width\":3}" "$AV")" 201
check "cantidad = largo × ancho" "$(body | jq -r .data.quantity)" 6.0000
check "presupuestista no aprueba mediciones" "$(req POST "/measurements/$CP/approve" "$TP" "{\"ids\":[\"$(body | jq -r .data.id)\"]}" "$AV")" 403
check "valuaciones de VIV-001" "$(req GET "/valuations/$PRJ" "$TP" "" "$AV")" 200
check "valuación 1 aprobada" "$(body | jq -r '.data.valuations[0].status')" APPROVED
V2=$(body | jq -r '.data.valuations[1].id')
check "valuación 2 en borrador" "$(req GET "/valuations/$PRJ/$V2" "$TP" "" "$AV" >/dev/null; body | jq -r .data.valuation.status)" DRAFT
check "carátula en PDF" "$(req GET "/valuations/$PRJ/$V2/export?doc=cover&format=pdf" "$TP" "" "$AV")" 200
check "detalle en Excel" "$(req GET "/valuations/$PRJ/$V2/export?doc=detail&format=xlsx" "$TP" "" "$AV")" 200
check "presupuestista no aprueba valuaciones" "$(req POST "/valuations/$PRJ/$V2/approve" "$TP" "" "$AV")" 403
check "curva S con avance real" "$(req GET "/schedule/$PRJ/cashflow" "$TP" "" "$AV" >/dev/null; body | jq -r '.data.actual != null')" true
echo "== Aumentos, disminuciones y obras extras"
check "actas de VIV-001" "$(req GET "/change-orders/$PRJ" "$TP" "" "$AV")" 200
check "acta 1 aprobada" "$(body | jq -r '.data.orders[0].status')" APPROVED
check "contrato modificado > original" "$(body | jq -r '(.data.contract.subtotal|tonumber) > (.data.contract.original|tonumber)')" true
C1=$(body | jq -r '.data.orders[0].id')
check "acta con dos obras extras" "$(req GET "/change-orders/$PRJ/$C1" "$TP" "" "$AV" >/dev/null; body | jq -r '[.data.rows[]|select(.own_extra)]|length')" 2
check "acta en PDF" "$(req GET "/change-orders/$PRJ/$C1/export?format=pdf" "$TP" "" "$AV")" 200
check "valuación muestra obras extras" "$(req GET "/valuations/$PRJ/$V2" "$TP" "" "$AV" >/dev/null; body | jq -r '[.data.rows[]|select(.origin=="EXTRA")]|length')" 2
check "presupuesto original intacto" "$(req GET "/projects/$PRJ/budget" "$TP" "" "$AV" >/dev/null; body | jq -r .data.itemsCount)" 8
check "acta aprobada no se modifica" "$(req PUT "/change-orders/$PRJ/$C1" "$TP" '{"title":"X"}' "$AV")" 409
check "residente no ve actas de otra empresa" "$(req GET "/change-orders/$PRJ" "$TR")" 404

echo "== Reconsideraciones de precios"
check "reconsideraciones de VIV-001" "$(req GET "/escalations/$PRJ" "$TP" "" "$AV")" 200
check "dos reconsideraciones" "$(body | jq -r ".data.escalations|length")" 2
check "Nº 1 polinómica aprobada" "$(body | jq -r ".data.escalations[0].method + \" \" + .data.escalations[0].status")" "POLYNOMIAL APPROVED"
check "reconocido > 0" "$(body | jq -r "(.data.totals.approved|tonumber) > 0")" true
check "sin diferencial cambiario en US$" "$(body | jq -r ".data.methods|join(\",\")")" "POLYNOMIAL,INPUTS"
E1=$(body | jq -r ".data.escalations[0].id"); E2=$(body | jq -r ".data.escalations[1].id")
check "coeficientes suman 1" "$(req GET "/escalations/$PRJ/$E1" "$TP" "" "$AV" >/dev/null; body | jq -r "[.data.families[].coefficient|tonumber]|add|.*10000|round")" 10000
check "reconsideración en PDF" "$(req GET "/escalations/$PRJ/$E1/export?format=pdf" "$TP" "" "$AV")" 200
check "aprobada no se modifica" "$(req PUT "/escalations/$PRJ/$E1" "$TP" "{\"notes\":\"x\"}" "$AV")" 409
check "por insumos: cemento cambiado" "$(req GET "/escalations/$PRJ/$E2" "$TP" "" "$AV" >/dev/null; body | jq -r "[.data.inputs[]|select(.code==\"CEM-GRIS\")|.current_value|tonumber == 10.5]|.[0]")" true
check "presupuestista no aprueba" "$(req POST "/escalations/$PRJ/$E2/approve" "$TP" "" "$AV")" 403
check "residente no ve reconsideraciones de otra empresa" "$(req GET "/escalations/$PRJ" "$TR")" 404

echo "== Cierre de obra"
check "VIV-001 sin cierre (vista previa)" "$(req GET "/closings/$PRJ" "$TP" "" "$AV" >/dev/null; body | jq -r ".data.closing")" null
check "VIV-001 bloqueada por documentos abiertos" "$(body | jq -r "[.data.checks[]|select(.level==\"error\")]|length > 0")" true
CAS=$(req GET "/project-picker?module=CLS_CLOSING&q=CAS-001" "$TP" "" "$AV" >/dev/null; body | jq -r ".data[0].id")
check "CAS-001 cerrada" "$(req GET "/closings/$CAS" "$TP" "" "$AV" >/dev/null; body | jq -r ".data.closing.status")" APPROVED
check "CAS-001: anticipo amortizado" "$(body | jq -r ".data.summary.advancePending")" 0.00
check "CAS-001: obra no ejecutada > 0" "$(body | jq -r "(.data.summary.unexecuted|tonumber) > 0")" true
check "cuadro de cierre en PDF" "$(req GET "/closings/$CAS/export?doc=table&format=pdf" "$TP" "" "$AV")" 200
check "acta de terminación en PDF" "$(req GET "/closings/$CAS/export?doc=act&format=pdf" "$TP" "" "$AV")" 200
check "obra cerrada no admite valuaciones" "$(req POST "/valuations/$CAS" "$TP" "{}" "$AV")" 409
check "código PROJECT_CLOSED" "$(body | jq -r .error.code)" PROJECT_CLOSED
check "residente no ve cierres de otra empresa" "$(req GET "/closings/$CAS" "$TR")" 404

echo "== Tablero, alertas y reportes"
check "cartera de obras" "$(req GET /dashboard/portfolio "$TP" "" "$AV")" 200
check "cartera: VIV-001 y CAS-001" "$(body | jq -r "[.data.projects[].code] as \$c|(\$c|index(\"VIV-001\")) != null and (\$c|index(\"CAS-001\")) != null")" true
check "CAS-001 cerrada en la cartera" "$(body | jq -r ".data.projects[]|select(.code==\"CAS-001\")|.closed")" true
check "VIV-001 con avance programado" "$(body | jq -r ".data.projects[]|select(.code==\"VIV-001\")|.programmedPct != null")" true
check "alertas" "$(req GET /dashboard/alerts "$TP" "" "$AV")" 200
check "alertas con conteo por nivel" "$(body | jq -r "(.data.counts|keys|sort|join(\",\"))")" "critical,info,warning"
check "catálogo de reportes" "$(req GET /dashboard/reports "$TP" "" "$AV")" 200
check "catálogo incluye la cartera" "$(body | jq -r "[.data[].code]|index(\"PORTFOLIO\") != null")" true
check "cartera en PDF" "$(req GET "/dashboard/reports/PORTFOLIO?format=pdf" "$TP" "" "$AV")" 200
check "registro de valuaciones en Excel" "$(req GET "/dashboard/reports/VALUATIONS?format=xlsx" "$TP" "" "$AV")" 200
check "reporte inexistente" "$(req GET "/dashboard/reports/OTRO?format=pdf" "$TP" "" "$AV")" 404
check "cartera del residente sin obras de otra empresa" "$(req GET /dashboard/portfolio "$TR" >/dev/null; body | jq -r "[.data.projects[].code]|index(\"VIV-001\") == null")" true
check "residente: mediciones solo de su obra" "$(req GET '/project-picker?module=PRJ_MEASUREMENTS' "$TR" >/dev/null; body | jq -r '[.data[].code]|join(",")')" LAG-001
check "residente no crea valuaciones" "$(req POST "/valuations/$(body | jq -r '.data[0].id')" "$TR" '{}')" 403
check "presupuestista no protege" "$(req POST "/projects/$CP/budget/protect" "$TP" "" "$AV")" 403
check "eliminar la copia" "$(req DELETE "/projects/$CP" "$TP" "" "$AV")" 200
check "la original sigue" "$(req GET "/projects/$PRJ/budget" "$TP" "" "$AV")" 200
check "residente: solo su obra asignada" "$(req GET /projects "$TR" >/dev/null; body | jq -r '[.data[].code]|join(",")')" LAG-001
check "residente no edita" "$(req POST "/projects/$(body | jq -r '.data[0].id')/budget/recalculate" "$TR")" 403

echo "== Tasas: registro manual y segregación de funciones"
TA=$(login administracion@obralia.local "$DEMO_PASS") || exit 1
CA=$(jq -r .activeCompany.id /tmp/session)
check "tasas vigentes" "$(req GET /rates/latest "$TA" "" "$CA")" 200
check "tasa paralela -> 422" "$(req POST /settings/rates "$TA" '{"date":"2026-12-01","type":"PARALLEL","rate":1050.5}' "$CA")" 422
s=$(req POST /settings/rates "$TA" '{"date":"2026-12-01","type":"BCV","rate":1050.5,"notes":"prueba smoke"}' "$CA"); check "tasa manual pendiente" "$s" 201
RID=$(body | jq -r .data.id)
check "quien la registra no la aprueba" "$(req POST "/settings/rates/$RID/approve" "$TA" "" "$CA")" 403
check "código SEGREGATION_OF_DUTIES" "$(body | jq -r .error.code)" SEGREGATION_OF_DUTIES
TG=$(login gerente@obralia.local "$DEMO_PASS") || exit 1
CG=$(jq -r .activeCompany.id /tmp/session)
check "admin de empresa NO aprueba tasas (módulo global)" "$(req POST "/settings/rates/$RID/approve" "$TG" "" "$CG")" 403
check "conversión 100 USD -> VES" "$(req GET '/rates/convert?amount=100&from=USD&to=VES&type=BCV' "$TA" "" "$CA")" 200

echo "== Administración de usuarios (gerente = admin de Ávila)"
check "gerente lista usuarios de Ávila" "$(req GET /admin/users "$TG" "" "$CG")" 200
check "gerente no ve empresas (plataforma)" "$(req GET /admin/companies "$TG" "" "$CG")" 403
ME=$(jq -r .user.id /tmp/session)
check "anti-bloqueo: no puede desactivarse" "$(req PUT "/admin/users/$ME" "$TG" '{"isActive":false}' "$CG")" 422
check "parámetros visibles" "$(req GET /settings/parameters "$TG" "" "$CG")" 200
check "parámetro inválido -> 422" "$(req PUT /settings/parameters "$TG" '{"values":{"budget.admin_pct":500}}' "$CG")" 422

echo "== Bloqueo por intentos fallidos"
for i in 1 2 3 4; do req POST /auth/login "" '{"email":"consulta@obralia.local","password":"incorrecta"}' >/dev/null; done
check "5º intento bloquea (423)" "$(req POST /auth/login "" '{"email":"consulta@obralia.local","password":"incorrecta"}')" 423
CID=$(req GET '/admin/users?q=consulta' "$TG" "" "$CG" >/dev/null; body | jq -r '.data[0].id')
check "admin de empresa desbloquea" "$(req POST "/admin/users/$CID/unlock" "$TG" "" "$CG")" 200
check "login tras desbloqueo" "$(req POST /auth/login "" "{\"email\":\"consulta@obralia.local\",\"password\":\"$DEMO_PASS\"}")" 200

echo
echo "Resultado: $PASS ok, $FAIL fallas"
[ "$FAIL" -eq 0 ]

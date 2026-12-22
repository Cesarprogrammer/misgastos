# Mis Finanzas

Sistema para controlar gastos, ingresos, tarjetas de crédito y compras a meses, con herramientas para mejorar tus finanzas personales.

**Stack:** Laravel 12 (API + Sanctum) · Vue 3 · Vuetify 3 · Pinia · Chart.js · SQL Server

## Funcionalidades

| Módulo | Qué hace |
|---|---|
| **Resumen** | Patrimonio neto, ingresos/gastos vs mes anterior, puntaje de salud financiera (0–100), consejos y alertas automáticas, regla 50/30/20, próximos pagos, gráficas |
| **Movimientos** | Ingresos, gastos (con cuenta o tarjeta), transferencias y pagos a tarjeta. Filtros, búsqueda y exportación a CSV/Excel |
| **Cuentas** | Efectivo, débito, ahorro e inversión con saldo calculado en tiempo real |
| **Tarjetas de crédito** | Límite, día de corte y de pago, tasa anual. Calcula deuda, disponible, % de uso, **pago para no generar intereses**, interés estimado si pagas solo el mínimo y el mejor día para comprar |
| **Compras a meses** | Meses sin y con intereses (sistema francés + IVA), tabla de amortización, control de mensualidades pagadas, proyección de 12 meses |
| **Préstamos** | Bancarios, de financiera, de nómina o de familiares; pagos mensuales, quincenales, catorcenales o semanales. Si solo conoces el pago, calcula la tasa real y el costo anual efectivo. Tabla de amortización, registro de pagos desde tus cuentas, alertas de atraso y simulador de **abono a capital** (terminar antes o pagar menos) |
| **Pagos fijos** | Renta, servicios y suscripciones con recordatorios; "Pagar" registra el gasto y programa el siguiente |
| **Mi auto** | Varios autos. Plan de mantenimiento (aceite, afinación, filtros, frenos, banda, anticongelante, clima/A-C, suspensión, transmisión, batería…) que avisa por km o por tiempo, lo que llegue primero, con fecha estimada según tu ritmo de manejo. Historial de servicios con varios conceptos por visita y garantía. Gasolina con rendimiento (km/l, método de tanque lleno) y alerta si baja. Llantas por posición: DOT/edad, dibujo en mm, vida útil, rotación, alineación y balanceo. Documentos (seguro, verificación, tenencia, licencia) con aviso de vencimiento. Costo por km y gasto mensual. Cada gasto puede quedar registrado en Movimientos |
| **Presupuestos** | Límite mensual por categoría, avance, proyección de gasto y sugerencia según tu promedio |
| **Metas de ahorro** | Metas con fecha objetivo, aportación mensual necesaria y fondo de emergencia |
| **Reportes** | Por periodo: evolución mensual, categorías, día de la semana, método de pago, mayores gastos |
| **Herramientas** | Pago mínimo vs pago fijo, bola de nieve vs avalancha, ¿contado o a meses?, interés compuesto, calculadora 50/30/20 |

## Requisitos

- PHP 8.2+ con las extensiones `sqlsrv` y `pdo_sqlsrv`
- Composer 2
- Node.js 20+
- SQL Server (probado con 2022)

## Instalación

```bash
composer install
npm install
cp .env.example .env   # si aún no existe
php artisan key:generate
```

Crea la base de datos `misgastos` en SQL Server y configura `.env`:

```env
DB_CONNECTION=sqlsrv
DB_HOST=localhost
DB_PORT=1433
DB_DATABASE=misgastos
DB_USERNAME=          # vacío = autenticación de Windows
DB_PASSWORD=
DB_TRUST_SERVER_CERTIFICATE=true
```

```bash
php artisan migrate
php artisan db:seed --class=DemoSeeder   # opcional: datos de ejemplo
npm run build
php artisan serve --port=8010
```

Abre http://127.0.0.1:8010. Usuario demo: **demo@misfinanzas.test** / **demo1234**.

Para desarrollo con recarga en caliente, en otra terminal: `npm run dev`.

## Respaldo

`scripts/backup-db.ps1` respalda la base en `C:\Respaldos\misgastos` (conserva 30 días; bitácora en `respaldo.log`).
Está programado con la tarea de Windows **"misgastos - respaldo diario"** (21:00; si el equipo estaba apagado, corre al encenderlo).

Para restaurar un respaldo (detén antes `php artisan serve`):

```sql
RESTORE DATABASE misgastos FROM DISK = 'C:\Respaldos\misgastos\misgastos_AAAA-MM-DD_HHMM.bak' WITH REPLACE;
```

## Notas de diseño

- **Saldos calculados, no almacenados.** El saldo de cada cuenta y la deuda de cada tarjeta se calculan a partir de los movimientos, así nunca se desincronizan.
  - Cuenta = saldo inicial + ingresos − gastos − transferencias salientes − pagos a tarjeta + transferencias entrantes.
  - Tarjeta = deuda inicial + compras + compras a meses (total con intereses, menos mensualidades ya pagadas antes de registrarlas) − pagos.
- **Compras a meses:** al registrarlas, el total cuenta como deuda de la tarjeta (consume línea de crédito). Marcar una mensualidad como pagada es solo control; el dinero sale cuando registras el *pago a tarjeta*.
- **Préstamos:** el dinero recibido es un movimiento tipo `prestamo` (suma a la cuenta, pero no cuenta como ingreso). Cada pago registrado es un gasto en "Pago de deudas" ligado al préstamo; si borras ese movimiento, el pago vuelve a quedar pendiente. Un abono a capital recalcula las cuotas pendientes y no se puede deshacer. La deuda de préstamos (capital pendiente) se resta del patrimonio y sus pagos cuentan en la relación deuda/ingreso.
- **SQL Server no permite varias rutas de `ON DELETE CASCADE`.** Solo `user_id` hace cascada; el resto de llaves foráneas son `NO ACTION` y los controladores hacen la limpieza (por ejemplo, al borrar una categoría sus movimientos quedan sin categoría).
- Se activa `PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE` en `config/database.php` para que los IDs lleguen como números al frontend.
- Los intereses incluyen IVA (16%), como se cobran en México.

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
| **Mi casa** | Equipos (minisplits, boiler, tinaco, refri, tanque de gas…) con su plan de mantenimiento por meses y garantías. Historial de servicios con proveedor. Luz con alerta de tarifa DAC y comparación entre recibos; agua con detección de posibles fugas; gas estacionario que estima la capacidad del tanque y cuándo pedir la siguiente carga. Predial (descuento de enero), seguro y cuotas con aviso de vencimiento. Directorio de proveedores con calificación y lo que te han cobrado. **Proyectos y remodelaciones**: cotizaciones para comparar, gasto real contra presupuesto y avance por etapas. **Patrimonio**: valor de la casa y plusvalía, crédito Infonavit/banco con saldo estimado a hoy (desde el último estado de cuenta, con aportación patronal), fecha en que lo terminas, intereses que faltan y simulador de abonos extra. El valor y el crédito se muestran por separado (no se restan: el crédito puede ser compartido o haber otros préstamos de la compra). Cada gasto puede quedar registrado en Movimientos |
| **Mi salud** | Solo el dinero (el expediente médico no vive aquí): gastos por persona y por tipo (consulta, dentista, terapia, estudios, hospital, medicinas, lentes), reembolsos del seguro, y cada gasto puede registrarse en Movimientos ya marcado como deducible (las medicinas de farmacia no). Seguro de gastos médicos o membresía: prima, próximo pago y cuánto pagarías de tu bolsa en una hospitalización (deducible + tope de coaseguro) contra tu fondo de emergencia. Chequeos que se repiten (dentista cada 6 meses, vista cada año…) con su próxima fecha y costo, que aparecen en el Plan de la quincena |
| **Mi retiro** | Afore en Ley 97: saldo (retiro, voluntarias, vivienda) con historial de estados de cuenta, semanas cotizadas contra las que se piden, y proyección a tu edad de retiro con las aportaciones que suben hasta 15% en 2030. Pensión estimada en pesos de hoy (más la Pensión para el Bienestar), simulador de aportación extra y cuánto aportar para llegar a tu meta. Aportaciones voluntarias que pueden registrarse en Movimientos y que cuentan en Deducibles (tope de 10% de tu ingreso, máx. 5 UMA) |
| **Súper** | Catálogo de productos (canasta básica, lavandería, limpieza del hogar, higiene; se puede cargar una lista sugerida) con cantidad por quincena y "mis básicos" que entran solos a cada lista. Guía de marcas (lo más saludable primero) y tamaños comunes por producto (Cloralex 250 ml … 5 L); al tocar un producto eliges marca, tamaño, cantidad y tienda en una sola ventana. Los precios guardan marca y tamaño, y se comparan por litro, kilo o rollo; el estimado de un tamaño nuevo se calcula del precio del tamaño más parecido. Listas de compra con estimado según el último precio en cada tienda, agrupadas por tienda o por pasillo, aviso si la lista rebasa tu presupuesto de Supermercado. Antes de salir puedes compartir la lista: PDF para imprimir o descargar (con cuadritos para palomear) o mensaje de texto directo a WhatsApp. En la tienda palomeas y corriges solo los precios que cambiaron; al cerrar, cada producto queda con su precio actual y el ticket de cada tienda puede registrarse como gasto. Análisis: estimado vs real, tu inflación personal, lo que más ha subido y en qué tienda conviene comprar cada cosa |
| **Plan de la quincena** | Con tus ingresos fijos (sueldo quincenal, semanal o mensual) arma tus quincenas de día de pago a día de pago. Para la actual y las 5 siguientes: lo que te entra, lo que ya salió de tus cuentas, los pagos que tocan (pagos fijos, tarjetas —el pago real que viene y los siguientes estimados con meses sin intereses y cargos fijos—, préstamos, crédito de la casa pagado directo, documentos y mantenimientos de Mi auto y Mi casa), el súper (tu lista abierta o tu promedio), lo que toca apartar para tus metas y tu gasto normal del día a día. Te dice cuánto te queda libre, cuánto puedes gastar al día y avisa si una quincena viene pesada o si no te alcanza antes de tu próximo pago. "Ya me pagaron" registra el ingreso y programa el siguiente |
| **Eventos del año** | Gastos grandes que llegan cada año (Reyes, regreso a clases, vacaciones, Navidad, cumpleaños…) e ingresos extra (aguinaldo, PTU), con lista sugerida para empezar. Reparte lo que falta entre las quincenas que quedan, lleva lo apartado y lo descuenta en el Plan de la quincena (cuando llega el gasto aparece cubierto). "Ya pasó" guarda lo real en el historial y lo programa para el año siguiente. **¿En qué uso mi aguinaldo?**: reparte un dinero extra en orden (tarjetas con intereses, atrasos, fondo de emergencia, lo que viene en 4 meses, préstamos caros, metas, una parte para ti y ahorro) |
| **Deducibles (SAT)** | Marca gastos como deducibles (médicos, hospital, lentes, seguro de gastos médicos, colegiaturas, transporte escolar, funerarios, donativos, retiro) con o sin factura; agrega deducciones que no son un gasto, como los intereses reales de la constancia de Infonavit. Aplica el tope general (5 UMA o 15% del ingreso) y los topes propios, avisa de gastos sin factura o pagados en efectivo, sugiere gastos de Salud/Educación/Seguros por revisar y estima cuánto te podría regresar el SAT |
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
- **Compras a meses:** al registrarlas, el total cuenta como deuda de la tarjeta (consume línea de crédito). El dinero sale de tu cuenta cuando registras el *pago a tarjeta*.
  - **Como gasto cuentan mes a mes:** cada mensualidad (con sus intereses) es gasto de su categoría en el mes de su fecha de pago, en el resumen, reportes y presupuestos (`App\Support\InstallmentSpending`). Si la adelantas o liquidas, cuenta el día que la marcas. Las mensualidades que ya estaban pagadas al registrar la compra no cuentan.
  - **Se marcan solas:** al pasar su fecha de pago, la mensualidad queda como pagada (ya se cobró en el estado de cuenta). Si no pagaste la tarjeta, ese saldo aparece como deuda revolvente con intereses.
- **Patrimonio** = cuentas − tarjetas − préstamos. Las metas de ahorro no se suman: son dinero apartado que ya está dentro de tus cuentas.
- **Préstamos:** el dinero recibido es un movimiento tipo `prestamo` (suma a la cuenta, pero no cuenta como ingreso). Cada pago registrado es un gasto en "Pago de deudas" ligado al préstamo; si borras ese movimiento, el pago vuelve a quedar pendiente. Un abono a capital recalcula las cuotas pendientes y no se puede deshacer. La deuda de préstamos (capital pendiente) se resta del patrimonio y sus pagos cuentan en la relación deuda/ingreso.
- **SQL Server no permite varias rutas de `ON DELETE CASCADE`.** Solo `user_id` hace cascada; el resto de llaves foráneas son `NO ACTION` y los controladores hacen la limpieza (por ejemplo, al borrar una categoría sus movimientos quedan sin categoría).
- Se activa `PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE` en `config/database.php` para que los IDs lleguen como números al frontend.
- Los intereses incluyen IVA (16%), como se cobran en México.

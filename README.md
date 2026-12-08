## Módulo de Acceso y Roles (Login)

Implementación inicial en **PHP puro**, **PDO (MySQL)** y sesiones del servidor (`$_SESSION`) para el control de acceso de un sistema de inventario de tienda de computadoras.

### Roles configurados
- **Administrador**
- **Despacho**
- **Supervisor**

### Base de datos y documentación
- **Script SQL:** [database/01_login_roles.sql](database/01_login_roles.sql)
- **Manual de usuario (PDF):** [docs/manual_usuario_login.pdf](docs/manual_usuario_login.pdf)

---

## Módulo de Dashboard Gerencial y Reportes

Implementación en **PHP puro**, **PDO (MySQL)**, **Bootstrap 5** y **Chart.js** para la visualización de indicadores clave en tiempo real y la generación de reportes auditables de inventario.

### Funcionalidades incluidas
- **Dashboard Gerencial (`public/dashboard.php`):** 4 tarjetas KPI (valorización de inventario, ventas acumuladas y del día, movimientos operativos y alertas de stock bajo), gráficas dinámicas por categoría y método de pago, y tablas de productos críticos y últimas ventas.
- **Reportes de Inventario (`public/reportes.php`):**
  - **Kardex por Producto:** Trazabilidad cronológica de entradas, salidas, anulaciones, saldos anteriores y saldos resultantes.
  - **Movimientos Generales:** Bitácora filtrable por rango de fechas, tipo de movimiento y producto.
  - **Valorización de Inventario:** Cálculo contable al costo de compra, precio de venta y utilidad proyectada por categoría.
- **Exportación:** Descarga directa en **CSV (Excel)** con codificación UTF-8 y vista optimizada para **Impresión / PDF**.

### Archivos y documentación
- **Vistas y controladores:** `public/dashboard.php`, `public/reportes.php` y navegación en `app/views/layout_inicio.php`
- **Manual de usuario (PDF):** [Docs/manual_usuario_dashboard_reportes.pdf](Docs/manual_usuario_dashboard_reportes.pdf)


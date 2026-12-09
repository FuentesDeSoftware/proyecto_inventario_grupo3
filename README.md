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


---

## Módulo de Catálogos (Proveedores, Categorías y Productos)

Administración de los catálogos base del inventario. Solo el **Administrador** puede crear, editar, activar y desactivar registros; **Despacho** y **Supervisor** tienen acceso de consulta.

### Archivos y documentación
- **Vistas y controladores:** `public/proveedores.php`, `public/categorias.php`, `public/productos.php`
- **Script SQL:** [database/02_catalogos.sql](database/02_catalogos.sql)
- **Manual de usuario (PDF):** [docs/manual_usuario_proveedores_categorias_productos.pdf](docs/manual_usuario_proveedores_categorias_productos.pdf)

- ---

## Módulo de Entradas de Inventario

Implementación en **PHP puro**, **PDO (MySQL)**, **Bootstrap 5** y **JavaScript** para el registro y control de los productos que ingresan al inventario de la tienda, mediante compras, abastecimiento o recepción de mercancía de proveedores.

### Funcionalidades incluidas

- **Registro de Entradas (`public/entradas.php`):** permite registrar entradas de productos asociados a un proveedor y número de documento, incluyendo observaciones.
- **Detalle de Productos:** permite agregar varios productos en una misma entrada, especificando cantidades y precios unitarios.
- **Cálculo Automático:** calcula los subtotales de cada producto y el total general de la entrada.
- **Actualización de Existencias:** al registrar una entrada, se incrementan las existencias de los productos correspondientes.
- **Historial de Entradas:** muestra los registros realizados con información del documento, proveedor, fecha, productos, unidades, total, estado y usuario responsable.
- **Búsqueda y Filtros:** permite localizar entradas por ID, número de documento o proveedor, además de filtrar por estado y rango de fechas.
- **Consulta de Entradas (`public/ver_entrada.php`):** permite visualizar los detalles de cada registro.
- **Edición de Entradas (`public/editar_entrada.php`):** permite actualizar entradas activas, aplicando las validaciones correspondientes y ajustando las existencias.
- **Seguridad y Permisos:** restringe las operaciones según el rol del usuario.

### Archivos y documentación

- **Lógica del módulo:** `app/core/Entradas.php`
- **Vistas y controladores:** `public/entradas.php`, `public/ver_entrada.php` y `public/editar_entrada.php`
- **JavaScript:** `public/assets/js/entradas.js`
- **Navegación:** `app/views/layout_inicio.php`
- **Manual de usuario:** `docs/manual_usuario_entradas.pdf`

---

## Módulo de Salidas de Inventario (Ventas, Retiros de Stock y Bitácora)

Implementación en **PHP puro**, **PDO (MySQL)**, **Bootstrap 5** y **JavaScript** para el registro de los productos que salen del inventario de la tienda. El módulo maneja dos tipos de salida, cada uno en su propia pantalla, y una bitácora que deja constancia de cada operación.

### Funcionalidades incluidas

- **Salida por venta (`public/ventas.php`):**
  - Carrito con buscador por nombre o código de barras (compatible con lector), cantidades editables y cálculo automático de subtotales y total.
  - Datos del cliente opcionales: nombre (por defecto "Consumidor Final") y RTN de 14 dígitos.
  - Pago en **efectivo** (con cálculo del cambio) o **tarjeta**.
  - ISV del 15 % incluido en el precio y desglosado en el comprobante.
  - Generación de **ticket de venta** numerado, con opción de impresión (`public/ticket.php`).
  - Historial de ventas con filtros por número de ticket y rango de fechas.
- **Salida por retiro de stock (`public/salidas.php`):**
  - Retiro de unidades por **producto dañado** o **producto devuelto**, con motivo obligatorio.
  - Confirmación previa que muestra el stock antes y después del retiro.
  - Acceso directo desde Existencias con el producto preseleccionado.
  - Historial de retiros con búsqueda por código o nombre y filtros por tipo y rango de fechas.
- **Actualización de existencias:** cada venta o retiro descuenta el stock del producto dentro de una transacción; si algo falla, no se guarda nada.
- **Validaciones:** cantidades enteras mayores que cero, stock suficiente, producto activo y efectivo que cubra el total. El precio de venta se toma siempre de la base de datos.
- **Alertas de stock:** aviso cuando un producto queda agotado o en su stock mínimo.
- **Bitácora:** pestaña disponible en Ventas y en Salidas que registra cada operación con fecha y hora, usuario, acción y descripción. El detalle muestra los productos afectados con su stock antes y después. Se puede filtrar por usuario y rango de fechas, y sus registros no se pueden editar ni eliminar.

### Roles y permisos

| Acción | Administrador | Despacho | Supervisor |
|---|:---:|:---:|:---:|
| Consultar historial de ventas y retiros | Sí | Sí | Sí |
| Registrar ventas y retiros | Sí | Sí | No |
| Consultar la bitácora | Sí | No | Sí |

### Archivos y documentación

- **Lógica del módulo:** `app/core/Ventas.php`, `app/core/Inventario.php` y `app/core/Bitacora.php`
- **Vistas y controladores:** `public/ventas.php`, `public/salidas.php`, `public/ticket.php` y `app/views/bitacora_tabla.php`
- **JavaScript:** `public/assets/js/ventas.js`, `public/assets/js/salidas.js`, `public/assets/js/ticket.js` y `public/assets/js/bitacora.js`
- **Scripts SQL:** [database/03_salidas.sql](database/03_salidas.sql), [database/04_ventas.sql](database/04_ventas.sql) y [database/05_bitacora.sql](database/05_bitacora.sql)
- **Manual de usuario (PDF):** [docs/manual_usuario_ventas_salidas.pdf](docs/manual_usuario_ventas_salidas.pdf)

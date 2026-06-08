# 📘 Bookify Pro — Resumen del proyecto y fases pendientes

> Documento de continuidad. Léelo cuando retomes el proyecto otro día.

---

## 🧭 ¿Qué es Bookify Pro?

Plataforma SaaS **multi-tenant** de reservas y gestión de citas. Cada negocio (clínica, barbería, coach, etc.) tiene su propia cuenta aislada, su configuración, su personal y sus reservas.

**Stack**:
- Backend: Laravel 12 + Sanctum (stateful con cookies) + MySQL
- Frontend: Angular 21 standalone + Tailwind 4

**URLs dev**:
- Backend: `http://localhost:8000`
- Frontend: `http://localhost:4200`

---

## 📁 Estructura del proyecto

```
C:\Users\Jose Medina\Documents\proyectos\
├── bookify-api\      ← Laravel (backend, puerto 8000)
└── bookify-client\   ← Angular (frontend, puerto 4200)
```

---

## ✅ Fases completadas

### **Fase 1 — Revisión de base** ✅
- Verificadas versiones, BD, conexiones.
- MySQL configurado (BD `bookify` en XAMPP).

### **Fase 2 — Auth SPA con Sanctum** ✅
**Backend** (`bookify-api/`):
- `bootstrap/app.php` → `$middleware->statefulApi()` + alias `tenant`
- `app/Http/Controllers/Api/AuthController.php` → `register`, `login`, `logout`, `me`
- `routes/api.php` → rutas con `Route::middleware('web')` para auth
- `.env` con `SANCTUM_STATEFUL_DOMAINS=localhost:4200,127.0.0.1:4200`

**Frontend** (`bookify-client/`):
- `src/app/core/auth.service.ts` con `csrfThen()` helper
- `src/app/features/auth/login/`, `register/`
- `src/app/app.config.ts` con `withXsrfConfiguration`
- `proxy.conf.json` con `/api` y `/sanctum`

**Cómo probar**:
1. `php artisan serve` en `bookify-api`
2. `npm start` en `bookify-client`
3. Abrir `http://localhost:4200` → te redirige a `/login`

### **Fase 3 — Multi-tenant** ✅
**Backend**:
- 2 migraciones nuevas: `tenants`, `tenant_user` (pivot con role)
- `app/Models/Tenant.php` + relaciones en `User.php`
- `app/Models/Scopes/TenantScope.php` (global scope)
- `app/Models/Concerns/BelongsToTenant.php` (trait auto-filtra)
- `app/Services/TenantContext.php` (singleton con tenant actual)
- `app/Http/Middleware/IdentifyTenant.php` (lee de sesión)
- `app/Http/Controllers/Api/TenantController.php` (`index`, `current`, `switch`)
- `app/Providers/AppServiceProvider.php` registra `TenantContext` como singleton

**Frontend**:
- `core/models/tenant.model.ts`
- `core/services/tenant-context.service.ts` con signals
- `core/guards/tenant.guard.ts`
- `features/settings/tenant-switcher/` con dropdown
- `provideAppInitializer` carga tenants + current tras auth

**Endpoints**:
- `GET /api/tenants`
- `GET /api/tenants/current`
- `POST /api/tenants/switch`

### **Fase 4 — Modelo de dominio** ✅
**Backend**: 8 migraciones + 7 modelos con `BelongsToTenant`:
- `branches`, `services`, `staff`, `service_staff` (pivot)
- `customers`, `bookings`, `working_hours`, `blocked_times`
- Enum `BookingStatus` (pending/confirmed/completed/cancelled/no_show)

**Frontend**: 5 features placeholder con estructura `list/` preparada.

### **Fase 5 — CRUD base** ✅
**Backend** (4 entidades: branches, services, staff, customers):
- 4 Resources (`BranchResource`, `ServiceResource`, etc.)
- 8 FormRequests (`Store` + `Update` por cada una)
- 4 Policies (autorización por rol: owner/admin/staff/receptionist)
- 4 Controllers con CRUD estándar (`index`, `store`, `show`, `update`, `destroy`)
- 20 rutas `apiResource()`

**Frontend**:
- 4 models con interface + payload
- Servicio CRUD genérico abstracto + 4 servicios específicos
- 8 componentes (4 list + 4 form) con Reactive Forms
- 16 rutas nuevas con `authGuard` + `tenantGuard`

**Importante**: Se añadió el trait `AuthorizesRequests` a `Controller.php` (necesario para `$this->authorize()`).

### **Fase 6 — Lógica de reservas** ✅
**Backend**:
- `app/Services/AvailabilityService.php` — núcleo de validación: working_hours, blocked_times, solapamientos, slots disponibles
- 3 Resources nuevas: `BookingResource`, `WorkingHourResource`, `BlockedTimeResource`
- 8 FormRequests: `Store/Update/Cancel/Reschedule` Booking + `Store/Update` WorkingHour + `Store/Update` BlockedTime
- 3 Policies: roles `owner/admin/receptionist` para bookings; `owner/admin` para horarios/bloqueos
- `BookingController` con 9 acciones:
  - `index` (filtros: status, staff, customer, branch, rango fecha, upcoming)
  - `store` (valida service↔staff, conflict, calcula `ends_at` desde duración)
  - `show`, `update`, `destroy`
  - `cancel` (PATCH), `confirm`, `reschedule`, `complete`, `noShow`
  - `availability` (GET, devuelve slots de 15min para staff+service+fecha)
- `WorkingHourController` y `BlockedTimeController` con CRUD estándar
- 20+ rutas nuevas en `routes/api.php`

**Frontend**:
- 3 models (`booking.model.ts`, `working-hour.model.ts`, `blocked-time.model.ts`)
- 3 services (`booking.service.ts` con `availability()`, `working-hour.service.ts`, `blocked-time.service.ts`)
- 6 componentes (list + form para cada entidad)
- Booking list con filtros (estado, staff, rango, "solo próximas") y acciones inline (confirmar/cancelar/completar/no-show/eliminar)
- Booking form con selectores + grid de slots disponibles en vivo (consume `/bookings/availability`)
- Rutas nuevas: `/bookings`, `/bookings/new`, `/bookings/:id/edit`, `/working-hours`, `/blocked-times` (+ new/edit)
- Home añade enlaces a "Horarios" y "Bloqueos"

**Endpoints clave**:
- `GET /api/bookings?status=pending&staff_id=X&from=...&upcoming=1`
- `GET /api/bookings/availability?staff_id=X&service_id=Y&date=2026-06-15`
- `PATCH /api/bookings/{id}/cancel|confirm|reschedule|complete|no-show`
- CRUD completo `/api/working-hours` y `/api/blocked-times`

### **Fase 7 — Dashboard** ✅
**Backend**:
- `app/Http/Controllers/Api/DashboardController.php` con 5 endpoints:
  - `GET /api/dashboard/summary` → KPIs (hoy: total/completadas/canceladas/no-show, próximas, ingresos día/semana/mes, ocupación)
  - `GET /api/dashboard/upcoming?limit=8` → próximas reservas
  - `GET /api/dashboard/top-services?days=30&limit=5` → ranking de servicios por nº reservas e ingreso
  - `GET /api/dashboard/staff-load?days=7` → reservas/minutos/ingresos por staff
  - `GET /api/dashboard/week-activity` → serie de 7 días (total/completadas/canceladas/ingresos)

**Frontend**:
- `core/models/dashboard.model.ts` con todos los tipos
- `core/services/dashboard.service.ts` con los 5 métodos
- `Home` reescrito como dashboard completo:
  - 4 KPI cards (reservas hoy, próximas, cancelaciones, ingresos del mes)
  - Barra de **ocupación del día** (minutos reservados / jornada)
  - Gráfico de barras CSS de **actividad 7d**
  - **Top servicios** con ranking y share %
  - **Carga por staff** con minutos reservados y desglose cancel/no-show
  - Lista de **próximas reservas** con badge de estado
  - Botón "Actualizar" + manejo de errores

**Verificación**: `ng build` OK (chunk `home` 17.75 kB), `php -l` OK, 54 rutas API totales.

### **Fase 8 — Reportes** ✅
**Backend** (`app/Http/Controllers/Api/ReportController.php`):
- `GET /api/reports/bookings` — listado detallado (límite 2000) con filtros: `from`, `to`, `branch_id`, `staff_id`, `service_id`, `customer_id`, `status`. Devuelve `totals` (count, revenue, ticket_avg, by_status) y filas con joins a service/staff/branch/customer
- `GET /api/reports/bookings.csv` — exportación CSV con `StreamedResponse`, fputcsv, chunk de 500, mismo set de filtros. Headers: `Content-Type: text/csv; charset=UTF-8` y nombre con timestamp
- `GET /api/reports/summary` — métricas agregadas: `totals` (count/confirmed/completed/cancelled/no_show/revenue/ticket_avg), `by_weekday` (agrupado con `DAYOFWEEK`), `by_branch`, `by_staff` (ordenado por count)

**Frontend** (`features/reports/`):
- `core/models/report.model.ts` con todos los tipos
- `core/services/report.service.ts` con `bookings()`, `summary()`, `exportCsvUrl()`
- `Reports` component standalone con:
  - Filtros: rango fechas (default últimos 30 días), sucursal, staff, estado
  - 4 KPIs: reservas en rango, ingresos confirmados, ticket promedio, cancelaciones
  - Gráfico de barras **días de la semana** (CSS, sin libs)
  - Tabla **por sucursal** y **por staff**
  - Tabla de **detalle** de reservas (scroll horizontal, hasta 2000 filas)
  - Botón "⬇ Exportar CSV" que enlaza a la URL con los mismos filtros (`target="_blank"`)
- Ruta `/reports` con `authGuard` + `tenantGuard`
- Enlace en la nav del Home

**Verificación**:
- `php -l` OK, 57 rutas API totales
- `ng build` OK, 0 warnings

### **Fase 9 — UX/UI Angular profesional** ✅
**Diseño global** (`src/styles.css` con tokens CSS):
- Tema oscuro unificado con variables (`--bg`, `--surface`, `--accent`, `--danger`, etc.)
- Sistema de componentes: `.shell`, `.card`, `.btn*`, `.form-*`, `.data-table`, `.badge-*`, `.alert-*`, `.modal-*`, `.empty-state`, `.loading-state`, `.kpi*`, `.bar*`, `.slot-picker`
- Animaciones (`@keyframes spin`, `fadeIn`, `zoomIn`) y scrollbars personalizados
- Auth: `.auth-wrapper`, `.auth-card`, `.auth-mark`

**Layout admin** (`core/layout/admin-shell.ts`):
- Shell con grid: sidebar fija 240px + topbar sticky + outlet
- Sidebar con marca, navegación agrupada en 3 secciones (Principal / Gestión / Configuración), footer con avatar+usuario
- Topbar con título dinámico de la página, `TenantSwitcher`, botón "Cerrar sesión"
- Mobile-friendly (sidebar oculta <900px)
- Modal de confirmación global (`ConfirmHost`) que se monta al final del shell

**Componentes UI** (`core/ui/`):
- `PageHeader` — header consistente con título, subtítulo, back link y slot de acciones
- `EmptyState` — empty state con icono, título, mensaje y slot
- `LoadingSpinner` — spinner CSS con tamaño `sm`/`lg` y label
- `BookingStatusBadge` — badge de estado reutilizable
- `ConfirmService` + `ConfirmHost` — reemplazo de `confirm()` y `prompt()` (parcial)

**Migración completa**:
- `Home`, `Bookings` (list+form), `Branches` (list+form), `Services` (list+form), `Staff` (list+form), `Customers` (list+form), `WorkingHours` (list+form), `BlockedTimes` (list+form), `Reports` migrados al shell
- Todos los `confirm()` reemplazados por `ConfirmService.ask()` (estilo danger/primary)
- Cada feature ahora usa `PageHeader`, `EmptyState`, `LoadingSpinner` y clases globales
- Eliminados ~10 archivos CSS duplicados de features

**Nueva página de Settings** (`features/settings/tenant-settings/`):
- Muestra datos del tenant actual (nombre, slug con copy-to-clipboard, estado, rol)
- Lista de negocios disponibles con su rol
- Ruta `/settings` enlazada en sidebar

**Rutas refactorizadas** (`app.routes.ts`):
- Rutas auth (login/register) en raíz
- Todas las rutas autenticadas agrupadas bajo `AdminShell` con `authGuard` + `tenantGuard`
- Carga lazy por feature mantenida

**Verificación**:
- `ng build` OK, 0 warnings, 0 errores
- Initial bundle 299 kB (era 277 kB), aceptable por el sistema de diseño añadido
- Lazy chunks: `admin-shell` 8.12 kB, `home` 8.91 kB

### **Fase 10 — Calidad y seguridad** ✅

**Factories** (`database/factories/`):
- 8 factories nuevas: `TenantFactory` (con estado `inactive`), `BranchFactory`, `ServiceFactory`, `StaffFactory`, `CustomerFactory`, `WorkingHourFactory` (con estados `forDay`, `morning`, `afternoon`), `BlockedTimeFactory`, `BookingFactory` (con estados `upcoming`, `today`, `completed`)
- `tenant_id` se setea automáticamente para que funcionen en tests sin `TenantContext`
- Todas las factories verifican `php -l` sin errores

**Modelos**: añadida relación `tenant()` y `tenant_id` a `$fillable` en los 7 modelos con `BelongsToTenant`

**DemoSeeder** (`database/seeders/DemoSeeder.php`):
- Crea tenant `demo-spa` + usuario `demo@bookify.test / secret123` (owner) + `recepcion@bookify.test / secret123` (receptionist)
- 1 branch, 5 services, 3 staff con horarios L-V 9-18 + Sábado 10-14, 5 customers, 9 bookings en varios estados
- Idempotente: si ya existe data para el tenant, no duplica

**Manejo de errores consistente** (`bootstrap/app.php`):
- `shouldRenderJsonWhen` para que rutas `api/*` y requests que esperan JSON siempre devuelvan JSON
- Handlers específicos para: `ValidationException` (422 con `errors`), `AuthenticationException` (401), `ModelNotFoundException` (404), `NotFoundHttpException` (404), y resto de `HttpExceptionInterface` con mensajes según código
- `StartSession` añadido al grupo `api` (necesario para que `IdentifyTenant` funcione con sesión)

**Tests Feature** (5 archivos, **26 tests, 87 assertions**):
- `AuthTest` — register, login, logout, me, validaciones
- `TenantTest` — listado, switch, aislamiento, tenants inactivos
- `BookingTest` — CRUD básico, conflict detection por working hours, solapamiento, cancel/confirm, availability, **aislamiento entre tenants**
- `ReportTest` — list filtrado, summary agregado, CSV stream
- `TenantScopedCrudTest` — branches index scoped por tenant, validación de customers, autorización de staff create

**Verificación**:
- `php artisan test`: **26 passed (87 assertions)**
- `php -l` en todos los archivos nuevos: OK

### **Fase 11 — Extras** ✅

**Página pública de reservas** (`app/Http/Controllers/Api/PublicBookingController.php`):
- `GET /api/public/{slug}` — info del tenant (servicios activos, staff activo con sus servicios, branches)
- `GET /api/public/{slug}/availability?staff_id=&service_id=&date=` — slots disponibles
- `POST /api/public/{slug}/bookings` — crea reserva con datos del cliente (reusa customer por email o crea nuevo)
- Validación completa: working_hours, blocked_times, conflict detection, service↔staff
- 404 si tenant no existe o está inactivo; 403 si `settings.public_booking_enabled = false`

**Frontend pública** (`features/public-booking/`):
- Ruta `/book/:slug` (sin auth) con stepper visual: Servicio → Profesional → Horario → Datos
- Slots en vivo, validación de formulario
- Pantalla de éxito al confirmar
- Diseño standalone (sin shell admin) con gradiente de fondo

**Calendario semanal de reservas** (`features/bookings/calendar/`):
- Ruta `/bookings/calendar` con grid CSS de 7 días × 12 horas (8-20h)
- Navegación prev/next week + botón "Hoy"
- Filtro por staff
- Eventos posicionados con `%` top/height según hora de inicio/fin
- Click en evento pending → confirma in-place via modal
- Coloreado por status, columna "Hoy" resaltada
- Link desde la vista de lista: "📅 Calendario"

**Settings** (`features/settings/tenant-settings/`):
- Nueva sección "Página pública de reservas" con URL `/book/{slug}` y botón para abrir en nueva pestaña
- Indica que las reservas públicas llegan como `pending` para confirmar

**Tests** (`tests/Feature/PublicBookingTest.php`, 7 tests):
- Info pública con/sin servicios activos
- 404 para tenant inactivo
- Crear reserva pública + customer
- Reutilización de customer por email
- Validación de campos requeridos
- 404 para slug inválido

**Verificación**:
- `php artisan test`: **33 passed (114 assertions)**
- `ng build`: OK, 0 warnings, 0 errores
- Nuevos chunks: `public-booking`, `booking-calendar`

### **Fase 12 — Deploy y GitHub** ✅

**Backend — composer scripts** (`bookify-api/composer.json`):
- `composer test` — PHPUnit con `config:clear` previo
- `composer lint` / `composer lint:fix` — Pint (style fixer de Laravel)
- `composer fresh` — `migrate:fresh --seed` (reset + seed)
- `composer seed:demo` — `db:seed --class=DemoSeeder` (idempotente)

**Backend — .env.example** actualizado:
- `APP_NAME="Bookify Pro"`, locale `es`, faker `es_ES`
- `DB_CONNECTION=mysql` por defecto con bloque comentado para SQLite
- `SANCTUM_STATEFUL_DOMAINS=localhost:4200,127.0.0.1:4200`
- `MAIL_FROM_ADDRESS="noreply@bookify.test"`

**Frontend — environments** (`bookify-client/src/environments/`):
- `environment.ts` — default fallback
- `environment.production.ts` — `apiBaseUrl: ''` (asume SPA en mismo origen que API)
- `environment.development.ts` — pre-existente, `apiBaseUrl: 'http://localhost:8000'`
- `angular.json` configurado con `fileReplacements` para dev/prod

**Frontend — scripts npm** (`bookify-client/package.json`):
- `build:dev` — development build
- `test:ci` — Vitest con ChromeHeadless
- `lint` / `lint:fix` / `format` — Prettier

**Frontend — Prettier**:
- `.prettierrc` con config (semi, singleQuote, 100 cols, etc.)
- `.prettierignore` excluyendo `dist`, `node_modules`, etc.

**Documentación**:
- `proyectos/README.md` (raíz) — overview del repo
- `bookify-api/README.md` — documentación completa: stack, features, setup paso-a-paso, credenciales demo, comandos, tests, API endpoints, arquitectura
- `bookify-client/README.md` — específico del frontend
- `.gitignore` raíz

**CI/CD**:
- `bookify-api/.github/workflows/ci.yml` — Job PHPUnit + Pint contra MySQL 8
- `bookify-client/.github/workflows/ci.yml` — Job Build + Lint contra Node 20
- Triggers en `push`/`pull_request` a `main` o `develop` filtrado por paths

**Verificación final**:
- `php artisan test`: **33 passed (114 assertions)**
- `vendor/bin/pint --test`: **111 files, 0 issues**
- `npm run lint`: **All files use Prettier code style**
- `npm run build`: **OK, 0 errors, 0 warnings**

**Pendiente (out of scope)**:
- Dockerfile / docker-compose para producción
- Variables de entorno adicionales (MAIL_*, CACHE_*, REDIS_*) documentadas para deploy
- Configuración de CORS específica para deploy con dominios cruzados
- Documentación de deploy a producción (PAS, Nginx, etc.)

---

### **Fase 13 — Platform Admin (super admin)** ✅

Agrega un **super admin** (independiente de los tenants) que puede crear negocios, asignar owners/admins/recepcionistas/staff en cualquier tenant, impersonar usuarios, y ver reservas cross-tenant.

**Backend**:

- Migración `2026_06_04_191113_add_is_super_admin_to_users_table.php` — añade `is_super_admin` boolean a `users`
- `User::is_super_admin` agregado a `$fillable` y `casts`
- `app/Http/Middleware/PlatformAdmin.php` — chequea el flag y alias `platform.admin` en `bootstrap/app.php`
- `app/Http/Controllers/Api/PlatformController.php` con 11 acciones:
  - `GET /api/platform/stats` — KPIs globales (tenants, users, super_admins, bookings totales/del mes)
  - `GET /api/platform/tenants` — lista todos los tenants con counts (users, bookings, services, staff)
  - `POST /api/platform/tenants` — crea tenant + su owner en un solo paso (transacción atómica)
  - `PATCH /api/platform/tenants/{tenant}` — actualiza nombre/slug/status
  - `DELETE /api/platform/tenants/{tenant}` — elimina (refusa si hay más de un owner)
  - `GET /api/platform/tenants/{tenant}/users` — lista miembros con su role
  - `POST /api/platform/tenants/{tenant}/users` — agrega/crea usuario con role (incluye owner)
  - `PATCH /api/platform/tenants/{tenant}/users/{user}` — cambia role/nombre
  - `DELETE /api/platform/tenants/{tenant}/users/{user}` — remueve del tenant
  - `POST /api/platform/tenants/{tenant}/impersonate` — login como cualquier user del tenant
  - `POST /api/platform/stop-impersonating` — vuelve al super admin
  - `GET /api/platform/bookings` — reservas cross-tenant (bypasea `TenantScope` con `forAllTenants()`); soporta filtros `from`, `to`, `tenant_id`, `status`
- 12 rutas registradas en `routes/api.php` bajo `auth:sanctum` + `platform.admin`
- `PlatformAdminSeeder` — crea `platform@bookify.test / secret123` con `is_super_admin = true`

**Frontend** (`bookify-client/src/app/`):

- `core/models/platform.model.ts` — `PlatformStats`, `PlatformTenant`, `PlatformTenantCreate`, `PlatformTenantUser`, `PlatformBooking`, `PlatformUserRole`
- `core/services/platform.service.ts` — todos los métodos del backend
- `core/user.model.ts` — añadido `is_super_admin?: boolean`
- `core/layout/admin-shell.ts` — `isSuperAdmin` computed, `sections` ahora computed; agrega la sección **"Plataforma"** al sidebar si el user es super admin
- `core/layout/admin-shell.html` — badge **"🛡 Super admin"** en el topbar
- 4 features nuevas en `features/platform/`:
  - `tenants-list/` — `PlatformTenantsList` con KPIs globales + tabla CRUD
  - `tenant-new/` — `PlatformTenantNew` form combinado tenant + owner
  - `tenant-users/` — `PlatformTenantUsers` con CRUD de usuarios + botón impersonar
  - `bookings/` — `PlatformBookings` cross-tenant con filtros (fecha, tenant, status)
- 4 rutas nuevas en `app.routes.ts`:
  - `/platform/tenants`
  - `/platform/tenants/new`
  - `/platform/tenants/:id/users`
  - `/platform/bookings`

**Decisiones importantes**:
1. `is_super_admin` es **independiente de los roles por tenant** — un super admin puede pertenecer a tenants también, pero por defecto no pertenece a ninguno.
2. El flujo normal de "tenant-user-management" **no permite crear owners** (solo admin/receptionist/staff) por seguridad; los owners solo se crean vía el flow de platform admin.
3. `platformBookings` **bypasea el `TenantScope`** vía `Booking::forAllTenants()`.
4. **Impersonation** usa `session().put('impersonated_user_id', ...)` + `session().put('impersonator_user_id', ...)` + `auth()->login($user)`. **Pendiente menor**: agregar al topbar un botón "Salir de impersonación" cuando `session.impersonator_user_id` esté presente.
5. El super admin no está limitado a `PlatformAdminSeeder` — cualquier tinker/DB puede promover usuarios seteando `is_super_admin = true`.

**Verificación**:
- `php artisan test`: **33 passed (114 assertions)** (sin cambios)
- `vendor/bin/pint --test`: **120 files, 0 issues**
- `npm run lint`: **All files use Prettier code style**
- `npm run build`: **OK, 0 errors**
- Verificación end-to-end manual: **16/16 escenarios OK** (middleware, stats, list, create tenant+owner, update, list users, attach user, impersonate, stop impersonate, cross-tenant bookings, destroy, 12 rutas registradas)

**Credenciales**:
- **Email**: `platform@bookify.test`
- **Password**: `secret123`
- (Creado vía `php artisan db:seed --class=PlatformAdminSeeder`)

---

## 🚧 Fases pendientes

### **Fase 6 — Lógica de reservas** ✅ Completada (ver arriba)

### **Fase 7 — Dashboard** ✅ Completada (ver arriba)

### **Fase 8 — Reportes** ✅ Completada (ver arriba)

### **Fase 9 — UX/UI Angular profesional** ✅ Completada (ver arriba)

### **Fase 10 — Calidad y seguridad** ✅ Completada (ver arriba)

### **Fase 11 — Extras** ✅ Completada (ver arriba)

### **Fase 12 — Deploy y GitHub** ✅ Completada (ver arriba)

---

## 🎉 Proyecto completo (13 fases)

Estado final:
- ✅ Backend Laravel 12 con 10 controllers (incl. Platform), 8 resources, 8 form requests, 6 policies, 8 factories, 2 seeders, 2 services
- ✅ Frontend Angular 21 con 15 features (11 anteriores + 4 de platform), sistema de diseño, calendario, página pública, panel platform admin
- ✅ 33 tests feature (114 assertions), todos pasan
- ✅ Pint lint (120 files, 0 issues) + Prettier (0 issues)
- ✅ Builds de producción limpios
- ✅ CI configurado para ambos proyectos
- ✅ Documentación completa

---

## 🔧 Cómo retomar el proyecto

### 1. Arrancar todo

**Terminal A** (en `bookify-api`):
```bash
cd ~/Documents/proyectos/bookify-api
php artisan serve
```

**Terminal B** (en `bookify-client`):
```bash
cd ~/Documents/proyectos/bookify-client
npm start
```

Abrir: **http://localhost:4200**

### 2. Si la BD está vacía

XAMPP debe estar corriendo. La BD `bookify` debe existir (ya está creada en MySQL).

```bash
cd ~/Documents/proyectos/bookify-api
php artisan migrate:fresh --force
```

### 3. Crear datos demo (tinker)

```bash
php artisan tinker --execute='
// Crear usuario demo
$u = App\Models\User::create([
    "name" => "Demo",
    "email" => "demo@bookify.test",
    "password" => bcrypt("secret123"),
]);

// Crear tenant y asignar como owner
$t = App\Models\Tenant::create([
    "name" => "Mi Negocio",
    "slug" => "mi-negocio",
    "status" => "active",
]);
$u->tenants()->attach($t->id, ["role" => "owner"]);

echo "Email: demo@bookify.test / secret123\n";
'
```

### 4. Si los cambios de Angular no se ven

Limpiar cache:
```bash
cd ~/Documents/proyectos/bookify-client
rm -rf .angular dist
npm start
```

---

## 🗂️ Mapa rápido de archivos importantes

### Backend (`bookify-api/`)

| Qué | Ruta |
|---|---|
| Rutas API | `routes/api.php` |
| Middleware pipeline | `bootstrap/app.php` |
| Auth controller | `app/Http/Controllers/Api/AuthController.php` |
| Tenant controller | `app/Http/Controllers/Api/TenantController.php` |
| CRUD controllers | `app/Http/Controllers/Api/{Branch,Service,Staff,Customer}Controller.php` |
| Platform admin | `app/Http/Controllers/Api/PlatformController.php` + `app/Http/Middleware/PlatformAdmin.php` |
| Tenancy core | `app/Models/Concerns/BelongsToTenant.php` + `app/Models/Scopes/TenantScope.php` + `app/Services/TenantContext.php` |
| Middleware tenant | `app/Http/Middleware/IdentifyTenant.php` |
| CORS | `config/cors.php` |
| Migraciones | `database/migrations/` (15 archivos) |

### Frontend (`bookify-client/`)

| Qué | Ruta |
|---|---|
| Rutas | `src/app/app.routes.ts` |
| Config global | `src/app/app.config.ts` |
| Auth service | `src/app/core/auth.service.ts` |
| Tenant context | `src/app/core/services/tenant-context.service.ts` |
| Login/Register | `src/app/features/auth/{login,register}/` |
| Tenant switcher | `src/app/features/settings/tenant-switcher/` |
| CRUD components | `src/app/features/{branches,services,staff,customers}/{list,form}/` |
| Platform admin | `src/app/features/platform/{tenants-list,tenant-new,tenant-users,bookings}/` |
| Proxy | `proxy.conf.json` |

---

## ⚠️ Errores comunes a recordar

| Error | Causa | Solución |
|---|---|---|
| `Call to undefined method Controller::authorize()` | Falta trait `AuthorizesRequests` | Ya está añadido en `app/Http/Controllers/Controller.php` |
| `Could not resolve "./features/branches/branches"` | Cache de build | Borrar `.angular` y reintentar |
| `Unknown reference DatePipe` en bookings | Falta import | Ya está importado |
| `HttpException 419` (CSRF) | No se llamó a `/sanctum/csrf-cookie` antes del POST | El helper `csrfThen()` lo hace automático |
| 401 después de login | Cookies no se comparten | Usar `localhost` (no `127.0.0.1`) en el navegador |

---

## 📌 Recordatorios (proyecto completo)

1. **Para arrancar todo**:
   ```bash
   # Terminal A
   cd bookify-api && php artisan serve
   # Terminal B
   cd bookify-client && npm start
   ```
2. **Credenciales demo**: `demo@bookify.test / secret123` (después de `php artisan migrate --seed`)
3. **Correr tests**: `cd bookify-api && composer test` (33 tests, 1.4s)
4. **Lint**: `composer lint` (backend) / `npm run lint` (frontend)
5. **URL pública**: `http://localhost:4200/book/demo-spa`
6. **Super admin (platform)**: `platform@bookify.test / secret123` (creado con `php artisan db:seed --class=PlatformAdminSeeder`). En el sidebar aparece la sección **"Plataforma"** con "Negocios" y "Reservas globales".

## 🚧 Posibles mejoras futuras (out of scope de las 12 fases)

- **Recordatorios por email**: Laravel Notifications + Queue job
- **Branding por tenant**: logo + color primario configurable
- **Onboarding wizard**: para nuevos usuarios
- **Multi-idioma**: i18n en español/inglés
- **PWA / Mobile app**: Capacitor o Ionic
- **Docker**: Dockerfile + docker-compose para dev y prod
- **Pasarela de pago**: Stripe para señas o prepago de reservas
- **Reportes avanzados**: forecasting, churn, customer lifetime value
- **Notificaciones en tiempo real**: WebSockets o SSE
- **API versioning**: `/api/v1/...`

---

*Última actualización: después de completar las 13 fases (incluye Platform Admin)*

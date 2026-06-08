# Bookify Pro

> Plataforma SaaS multi-tenant de reservas y gestión de citas. Cada negocio (clínica, barbería, coach, etc.) tiene su cuenta aislada con su propia configuración, personal y reservas.

![Status](https://img.shields.io/badge/status-MVP-blue)
![Laravel](https://img.shields.io/badge/Laravel-12-red)
![Angular](https://img.shields.io/badge/Angular-21-DD0031)
![MySQL](https://img.shields.io/badge/MySQL-8-blue)

## ✨ Características

- **Multi-tenant** con aislamiento total por negocio (cambio de contexto en sesión).
- **Reservas** con validación completa de disponibilidad (jornada del staff, bloqueos, solapamientos).
- **Dashboard** con KPIs: reservas hoy, próximas, cancelaciones, ingresos, ocupación, top servicios, carga por staff.
- **Reportes** con filtros (rango, sucursal, staff, estado) y exportación CSV.
- **Vista de calendario** semanal con eventos posicionados por hora.
- **Página pública de reservas** compartible (`/book/{slug}`) — sin auth, los clientes agendan y la reserva llega como pendiente.
- **Auth SPA con Sanctum** (stateful con cookies, CSRF protegido).
- **Roles**: `owner`, `admin`, `receptionist`, `staff`, `customer`.
- **UI profesional** con dark theme, sistema de diseño (cards, tablas, formularios, modales) sin librerías externas pesadas.

## 🧱 Stack

| Capa | Tecnología |
|------|-----------|
| Backend | Laravel 12 + Sanctum + MySQL/SQLite |
| Frontend | Angular 21 standalone + Tailwind 4 |
| Auth | Sanctum (stateful API, cookies) |
| Tests | PHPUnit 11 (33 tests feature) |

## 📁 Estructura

```
proyectos/
├── bookify-api/      ← Laravel (backend, puerto 8000)
│   ├── app/
│   │   ├── Http/Controllers/Api/    ← 9 controllers
│   │   ├── Http/Requests/           ← Form requests
│   │   ├── Http/Resources/          ← API resources
│   │   ├── Http/Middleware/         ← IdentifyTenant
│   │   ├── Models/                  ← 8 modelos con BelongsToTenant
│   │   ├── Policies/                ← 6 policies
│   │   └── Services/                ← TenantContext, AvailabilityService
│   ├── database/
│   │   ├── factories/               ← 8 factories
│   │   ├── seeders/DemoSeeder.php   ← Datos demo reproducibles
│   │   └── migrations/              ← 14 migraciones
│   ├── routes/api.php
│   └── tests/Feature/               ← 6 archivos, 33 tests
│
└── bookify-client/   ← Angular (frontend, puerto 4200)
    ├── src/
    │   ├── app/
    │   │   ├── core/                ← Auth, tenant context, modelos, services
    │   │   │   ├── ui/              ← Componentes UI reutilizables
    │   │   │   └── layout/         ← AdminShell (sidebar + topbar)
    │   │   └── features/            ← 11 features (auth, bookings, reports, etc.)
    │   ├── environments/             ← environment.ts / .production.ts
    │   └── styles.css               ← Sistema de diseño global
    └── proxy.conf.json              ← Proxy dev → backend
```

## 🚀 Quick start

### Requisitos

- PHP 8.2+ con extensiones: `pdo_mysql` o `pdo_sqlite`, `mbstring`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`
- Composer
- Node.js 20+ y npm
- MySQL 8 o SQLite (XAMPP/WAMP/MAMP funcionan perfecto en local)

### 1. Backend

```bash
cd bookify-api
cp .env.example .env

# Edita .env si usas MySQL:
#   DB_CONNECTION=mysql
#   DB_HOST=127.0.0.1
#   DB_PORT=3306
#   DB_DATABASE=bookify
#   DB_USERNAME=root
#   DB_PASSWORD=
# Crea la base de datos `bookify` en MySQL primero.

composer install
php artisan key:generate

# Migrar + sembrar datos demo
php artisan migrate --seed
# (equivalente a: php artisan migrate && php artisan db:seed --class=DemoSeeder)

# Iniciar el servidor
php artisan serve
```

El backend queda en `http://localhost:8000`.

### 2. Frontend

```bash
cd bookify-client
npm install
npm start
```

El frontend queda en `http://localhost:4200` y automáticamente proxifica `/api/*` y `/sanctum/*` al backend.

## 🔐 Credenciales demo

Después de `php artisan db:seed`:

| Email | Password | Rol |
|-------|----------|-----|
| `demo@bookify.test` | `secret123` | Owner (dueño del negocio "Demo Spa") |
| `recepcion@bookify.test` | `secret123` | Receptionist |

La seeder crea un tenant `demo-spa` con:
- 1 sucursal
- 5 servicios (corte, coloración, manicura, pedicura, masaje)
- 3 miembros de staff con horarios L-V 9-18 + Sábado 10-14
- 5 clientes
- 9 reservas en distintos estados (pending, confirmed, completed, cancelled, no_show)
- 1 bloqueo de horario

## 🌐 URL pública de reservas

Comparte esta URL con clientes para que agenden sin necesidad de cuenta:

```
http://localhost:4200/book/demo-spa
```

Las reservas creadas llegan como `pending` al panel para que las confirmes.

## 🛠️ Comandos útiles

### Backend

```bash
# Tests
composer test                  # PHPUnit (33 tests, ~1.4s)

# Lint
composer lint                  # Pint --test (dry-run)
composer lint:fix              # Pint (auto-fix)

# Datos
php artisan migrate:fresh --seed   # Reset + seed
php artisan db:seed --class=DemoSeeder  # Solo seed (idempotente)

# Limpiar caches
php artisan optimize:clear
```

### Frontend

```bash
npm start              # ng serve (dev con HMR)
npm run build          # ng build (producción)
npm run build:dev      # ng build --configuration development
npm run lint           # prettier --check
npm run lint:fix       # prettier --write
npm test               # ng test (Vitest)
```

## 🧪 Tests

```
PHPUnit 11
  ✓ AuthTest             7 tests   (register, login, logout, me, 401)
  ✓ TenantTest           5 tests   (listado, switch, aislamiento, inactivos)
  ✓ BookingTest          7 tests   (CRUD, conflict detection, aislamiento)
  ✓ ReportTest           3 tests   (list, summary, CSV stream)
  ✓ TenantScopedCrudTest 3 tests   (CRUD scoped + autorización)
  ✓ PublicBookingTest    7 tests   (info pública, crear reserva, customer reuse)
  ─────────────────────────────────
  Total: 32 tests, 114 assertions
```

Correr con `composer test` (or `php artisan test`).

## 🔌 API endpoints (resumen)

### Auth
- `POST /api/register` · `POST /api/login` · `POST /api/logout` · `GET /api/user`

### Tenant
- `GET /api/tenants` · `GET /api/tenants/current` · `POST /api/tenants/switch`

### CRUD (todos con `auth:sanctum` + `tenant`)
- `/api/branches` · `/api/services` · `/api/staff` · `/api/customers`
- `/api/working-hours` · `/api/blocked-times`

### Bookings
- `GET /api/bookings?status=&staff_id=&from=&to=&upcoming=1`
- `POST /api/bookings` — crea con validación de disponibilidad
- `PATCH /api/bookings/{id}/{cancel|confirm|reschedule|complete|no-show}`
- `GET /api/bookings/availability?staff_id=&service_id=&date=`

### Dashboard
- `GET /api/dashboard/{summary|upcoming|top-services|staff-load|week-activity}`

### Reports
- `GET /api/reports/bookings?from=&to=&branch_id=&staff_id=&status=`
- `GET /api/reports/bookings.csv` — exportación
- `GET /api/reports/summary` — métricas agregadas

### Public (sin auth)
- `GET /api/public/{slug}` — info del tenant
- `GET /api/public/{slug}/availability?staff_id=&service_id=&date=`
- `POST /api/public/{slug}/bookings` — crea reserva con datos del cliente

## 🏛️ Arquitectura

### Multi-tenancy

Cada modelo con `BelongsToTenant` (Branch, Service, Staff, Customer, Booking, WorkingHour, BlockedTime) tiene un **global scope** que filtra por `tenant_id`. El `IdentifyTenant` middleware lee `current_tenant_id` de la sesión y setea el `TenantContext` (singleton). El boot hook de `BelongsToTenant` auto-asigna `tenant_id` al crear registros.

### Disponibilidad

`AvailabilityService` centraliza toda la lógica de validación de reservas:
1. `isWithinWorkingHours` — chequea que el slot esté dentro de la jornada del staff ese día.
2. `hasBlockedTimeOverlap` — verifica que no haya bloqueos que se solapen.
3. `hasBookingOverlap` — verifica que no haya reservas activas (pending/confirmed) que se solapen.
4. `getConflictReason` — devuelve un mensaje legible en español.

`getAvailableSlots` genera slots de N minutos (default 15) para una fecha, dentro de la jornada, marcando cuáles están disponibles.

### Frontend

- **Standalone components** con `signal()` para reactividad local.
- **Routing** lazy por feature: `loadComponent` en cada ruta.
- **AdminShell** con grid layout (sidebar + topbar) envolviendo las rutas autenticadas.
- **Sistema de diseño** global en `src/styles.css` con tokens CSS (sin Tailwind utility-first masivo, sí usa Tailwind 4 para reset/baseline).
- **Componentes UI reutilizables**: `PageHeader`, `EmptyState`, `LoadingSpinner`, `BookingStatusBadge`, `ConfirmHost`.

## 🚢 Deploy

> Work in progress (Fase 12).

Pendiente:
- Pipeline CI con GitHub Actions (lint + test + build).
- Dockerfile / docker-compose para producción.
- Documentación de variables de entorno adicionales (MAIL_*, CACHE_*).

## 📄 Licencia

MIT.

---

Construido con ❤️ durante 11 fases de desarrollo iterativo.

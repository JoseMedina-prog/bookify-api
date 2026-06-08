<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function bookings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
        ]);

        $bookings = $this->queryBookings($validated)
            ->with(['branch', 'service', 'staff', 'customer'])
            ->orderBy('starts_at')
            ->limit(2000)
            ->get();

        $total = (clone $bookings)->count();
        $billable = $bookings->filter(fn ($b) => in_array($b->status, [
            BookingStatus::Confirmed,
            BookingStatus::Completed,
        ], true));
        $revenue = (float) $billable->sum('price');
        $ticketAvg = $billable->count() > 0
            ? round($revenue / $billable->count(), 2)
            : 0.0;

        $statusCounts = [];
        foreach (BookingStatus::cases() as $case) {
            $statusCounts[$case->value] = $bookings->where('status', $case->value)->count();
        }

        return response()->json([
            'filters' => $validated,
            'totals' => [
                'count' => $total,
                'revenue' => round($revenue, 2),
                'ticket_avg' => $ticketAvg,
                'by_status' => $statusCounts,
            ],
            'bookings' => $bookings->map(fn ($b) => [
                'id' => $b->id,
                'starts_at' => $b->starts_at?->toIso8601String(),
                'ends_at' => $b->ends_at?->toIso8601String(),
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'price' => (float) $b->price,
                'duration_minutes' => $b->starts_at && $b->ends_at
                    ? $b->starts_at->diffInMinutes($b->ends_at)
                    : null,
                'branch' => $b->branch?->name,
                'service' => $b->service?->name,
                'staff' => $b->staff?->name,
                'customer' => $b->customer?->name,
                'notes' => $b->notes,
            ])->values(),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
        ]);

        $filename = 'bookings-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($validated) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'ID',
                'Inicio',
                'Fin',
                'Duración (min)',
                'Estado',
                'Precio',
                'Sucursal',
                'Servicio',
                'Staff',
                'Cliente',
                'Notas',
            ]);

            $this->queryBookings($validated)
                ->with(['branch', 'service', 'staff', 'customer'])
                ->orderBy('starts_at')
                ->chunk(500, function ($chunk) use ($out) {
                    foreach ($chunk as $b) {
                        fputcsv($out, [
                            $b->id,
                            $b->starts_at?->toDateTimeString(),
                            $b->ends_at?->toDateTimeString(),
                            $b->starts_at && $b->ends_at
                                ? $b->starts_at->diffInMinutes($b->ends_at)
                                : '',
                            $b->status->label(),
                            number_format((float) $b->price, 2, '.', ''),
                            $b->branch?->name ?? '',
                            $b->service?->name ?? '',
                            $b->staff?->name ?? '',
                            $b->customer?->name ?? '',
                            $b->notes ?? '',
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer'],
            'staff_id' => ['nullable', 'integer'],
        ]);

        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'])->startOfDay()
            : CarbonImmutable::now()->subDays(29)->startOfDay();
        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();

        $base = Booking::query()
            ->whereBetween('starts_at', [$from, $to]);

        if (! empty($validated['branch_id'])) {
            $base->where('branch_id', $validated['branch_id']);
        }
        if (! empty($validated['staff_id'])) {
            $base->where('staff_id', $validated['staff_id']);
        }

        $byWeekdayBookings = (clone $base)
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->get(['starts_at', 'price']);

        $weekdayLabels = [
            0 => 'Domingo',
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
        ];

        $weekdayStats = [];
        foreach ($byWeekdayBookings as $b) {
            $dow = (int) $b->starts_at->dayOfWeek;
            if (! isset($weekdayStats[$dow])) {
                $weekdayStats[$dow] = ['count' => 0, 'revenue' => 0.0];
            }
            $weekdayStats[$dow]['count']++;
            $weekdayStats[$dow]['revenue'] += (float) $b->price;
        }

        $byDay = [];
        for ($d = 0; $d <= 6; $d++) {
            $stats = $weekdayStats[$d] ?? ['count' => 0, 'revenue' => 0.0];
            $byDay[] = [
                'dow' => $d,
                'weekday' => $weekdayLabels[$d],
                'count' => $stats['count'],
                'revenue' => round($stats['revenue'], 2),
            ];
        }

        $byBranch = Booking::query()
            ->selectRaw('branch_id, COUNT(*) as total, SUM(price) as revenue')
            ->whereBetween('starts_at', [$from, $to])
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->when(! empty($validated['branch_id']), fn ($q) => $q->where('branch_id', $validated['branch_id']))
            ->groupBy('branch_id')
            ->with('branch')
            ->get()
            ->map(fn ($r) => [
                'branch_id' => $r->branch_id,
                'name' => $r->branch?->name ?? 'Sin sucursal',
                'count' => (int) $r->total,
                'revenue' => round((float) $r->revenue, 2),
            ])->values();

        $byStaff = Booking::query()
            ->selectRaw('staff_id, COUNT(*) as total, SUM(price) as revenue')
            ->whereBetween('starts_at', [$from, $to])
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->when(! empty($validated['staff_id']), fn ($q) => $q->where('staff_id', $validated['staff_id']))
            ->groupBy('staff_id')
            ->with('staff')
            ->get()
            ->map(fn ($r) => [
                'staff_id' => $r->staff_id,
                'name' => $r->staff?->name ?? '—',
                'count' => (int) $r->total,
                'revenue' => round((float) $r->revenue, 2),
            ])
            ->sortByDesc('count')
            ->values();

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show")
            ->selectRaw("SUM(CASE WHEN status IN ('confirmed','completed') THEN price ELSE 0 END) as revenue")
            ->first();

        $revenue = (float) ($totals->revenue ?? 0);
        $confirmedCount = (int) ($totals->confirmed ?? 0) + (int) ($totals->completed ?? 0);
        $ticketAvg = $confirmedCount > 0 ? round($revenue / $confirmedCount, 2) : 0.0;

        return response()->json([
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'branch_id' => $validated['branch_id'] ?? null,
                'staff_id' => $validated['staff_id'] ?? null,
            ],
            'totals' => [
                'count' => (int) ($totals->total ?? 0),
                'confirmed' => (int) ($totals->confirmed ?? 0),
                'completed' => (int) ($totals->completed ?? 0),
                'cancelled' => (int) ($totals->cancelled ?? 0),
                'no_show' => (int) ($totals->no_show ?? 0),
                'revenue' => round($revenue, 2),
                'ticket_avg' => $ticketAvg,
            ],
            'by_weekday' => $byDay,
            'by_branch' => $byBranch,
            'by_staff' => $byStaff,
        ]);
    }

    private function queryBookings(array $filters)
    {
        $q = Booking::query()
            ->when(! empty($filters['from']), fn ($q) => $q->where('starts_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay()))
            ->when(! empty($filters['to']), fn ($q) => $q->where('starts_at', '<=', CarbonImmutable::parse($filters['to'])->endOfDay()))
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['staff_id']), fn ($q) => $q->where('staff_id', $filters['staff_id']))
            ->when(! empty($filters['service_id']), fn ($q) => $q->where('service_id', $filters['service_id']))
            ->when(! empty($filters['customer_id']), fn ($q) => $q->where('customer_id', $filters['customer_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']));

        return $q;
    }
}

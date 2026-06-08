<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Staff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $now = CarbonImmutable::now();
        $startOfDay = $now->startOfDay();
        $endOfDay = $now->endOfDay();
        $startOfWeek = $now->startOfWeek();
        $endOfWeek = $now->endOfWeek();
        $startOfMonth = $now->startOfMonth();
        $endOfMonth = $now->endOfMonth();

        $todayCount = Booking::query()
            ->whereBetween('starts_at', [$startOfDay, $endOfDay])
            ->count();

        $upcomingCount = Booking::query()
            ->where('starts_at', '>=', $now)
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value])
            ->count();

        $cancelledToday = Booking::query()
            ->where('status', BookingStatus::Cancelled->value)
            ->whereBetween('cancelled_at', [$startOfDay, $endOfDay])
            ->count();

        $completedToday = Booking::query()
            ->where('status', BookingStatus::Completed->value)
            ->whereBetween('starts_at', [$startOfDay, $endOfDay])
            ->count();

        $noShowToday = Booking::query()
            ->where('status', BookingStatus::NoShow->value)
            ->whereBetween('starts_at', [$startOfDay, $endOfDay])
            ->count();

        $revenueToday = (float) Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->whereBetween('starts_at', [$startOfDay, $endOfDay])
            ->sum('price');

        $revenueWeek = (float) Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->whereBetween('starts_at', [$startOfWeek, $endOfWeek])
            ->sum('price');

        $revenueMonth = (float) Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->whereBetween('starts_at', [$startOfMonth, $endOfMonth])
            ->sum('price');

        $occupancyMinutes = $this->calculateOccupiedMinutes($startOfDay, $endOfDay);
        $availableMinutes = $this->calculateAvailableMinutes($startOfDay, $endOfDay);
        $occupancy = $availableMinutes > 0
            ? round(($occupancyMinutes / $availableMinutes) * 100, 1)
            : 0.0;

        return response()->json([
            'today' => [
                'total' => $todayCount,
                'completed' => $completedToday,
                'cancelled' => $cancelledToday,
                'no_show' => $noShowToday,
                'revenue' => round($revenueToday, 2),
            ],
            'upcoming' => $upcomingCount,
            'revenue' => [
                'today' => round($revenueToday, 2),
                'week' => round($revenueWeek, 2),
                'month' => round($revenueMonth, 2),
            ],
            'occupancy' => [
                'percentage' => $occupancy,
                'occupied_minutes' => $occupancyMinutes,
                'available_minutes' => $availableMinutes,
            ],
            'generated_at' => $now->toIso8601String(),
        ]);
    }

    public function upcoming(Request $request): JsonResponse
    {
        $limit = min(20, max(1, $request->integer('limit', 8)));

        $bookings = Booking::query()
            ->with(['service', 'staff', 'customer'])
            ->where('starts_at', '>=', now())
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value])
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();

        return response()->json([
            'upcoming' => $bookings->map(fn ($b) => [
                'id' => $b->id,
                'starts_at' => $b->starts_at?->toIso8601String(),
                'ends_at' => $b->ends_at?->toIso8601String(),
                'status' => $b->status->value,
                'status_label' => $b->status->label(),
                'status_color' => $b->status->color(),
                'service' => $b->service ? ['id' => $b->service->id, 'name' => $b->service->name] : null,
                'staff' => $b->staff ? ['id' => $b->staff->id, 'name' => $b->staff->name] : null,
                'customer' => $b->customer ? ['id' => $b->customer->id, 'name' => $b->customer->name] : null,
                'price' => (float) $b->price,
            ])->values(),
        ]);
    }

    public function topServices(Request $request): JsonResponse
    {
        $days = max(1, min(365, $request->integer('days', 30)));
        $limit = min(20, max(1, $request->integer('limit', 5)));
        $from = CarbonImmutable::now()->subDays($days);

        $rows = Booking::query()
            ->select('service_id', DB::raw('COUNT(*) as total'), DB::raw('SUM(price) as revenue'))
            ->where('starts_at', '>=', $from)
            ->whereNotIn('status', [BookingStatus::Cancelled->value])
            ->groupBy('service_id')
            ->orderByDesc('total')
            ->limit($limit)
            ->with('service')
            ->get();

        return response()->json([
            'period_days' => $days,
            'services' => $rows->map(function ($row) {
                return [
                    'service_id' => $row->service_id,
                    'name' => $row->service?->name ?? '—',
                    'color' => $row->service?->color ?? '#38bdf8',
                    'bookings_count' => (int) $row->total,
                    'revenue' => round((float) $row->revenue, 2),
                ];
            })->values(),
        ]);
    }

    public function staffLoad(Request $request): JsonResponse
    {
        $days = max(1, min(90, $request->integer('days', 7)));
        $from = CarbonImmutable::now()->subDays($days);
        $to = CarbonImmutable::now();

        $staff = Staff::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $rows = Booking::query()
            ->select(
                'staff_id',
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed"),
                DB::raw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled"),
                DB::raw("SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show"),
                DB::raw('SUM(price) as revenue'),
            )
            ->whereBetween('starts_at', [$from, $to])
            ->groupBy('staff_id')
            ->get()
            ->keyBy('staff_id');

        $data = $staff->map(function ($s) use ($rows) {
            $r = $rows->get($s->id);
            $total = (int) ($r->total ?? 0);
            $minutes = (int) Booking::query()
                ->where('staff_id', $s->id)
                ->whereBetween('starts_at', [CarbonImmutable::now()->subDays(7), CarbonImmutable::now()])
                ->whereNotIn('status', [BookingStatus::Cancelled->value])
                ->select(DB::raw('SUM(TIMESTAMPDIFF(MINUTE, starts_at, ends_at)) as minutes'))
                ->value('minutes') ?? 0;

            return [
                'staff_id' => $s->id,
                'name' => $s->name,
                'specialty' => $s->specialty,
                'bookings_count' => $total,
                'completed' => (int) ($r->completed ?? 0),
                'cancelled' => (int) ($r->cancelled ?? 0),
                'no_show' => (int) ($r->no_show ?? 0),
                'revenue' => round((float) ($r->revenue ?? 0), 2),
                'load_minutes_week' => $minutes,
            ];
        })->values();

        return response()->json([
            'period_days' => $days,
            'staff' => $data,
        ]);
    }

    public function weekActivity(Request $request): JsonResponse
    {
        $start = CarbonImmutable::now()->subDays(6)->startOfDay();

        $bookings = Booking::query()
            ->select(
                DB::raw('DATE(starts_at) as date'),
                DB::raw('COUNT(*) as total'),
                DB::raw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed"),
                DB::raw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled"),
                DB::raw('SUM(price) as revenue'),
            )
            ->where('starts_at', '>=', $start)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $start->addDays($i)->toDateString();
            $row = $bookings->get($d);
            $days[] = [
                'date' => $d,
                'weekday' => $start->addDays($i)->dayName,
                'total' => (int) ($row->total ?? 0),
                'completed' => (int) ($row->completed ?? 0),
                'cancelled' => (int) ($row->cancelled ?? 0),
                'revenue' => round((float) ($row->revenue ?? 0), 2),
            ];
        }

        return response()->json(['days' => $days]);
    }

    private function calculateOccupiedMinutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $total = 0;
        $bookings = Booking::query()
            ->whereIn('status', [BookingStatus::Pending->value, BookingStatus::Confirmed->value, BookingStatus::Completed->value])
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->get(['starts_at', 'ends_at']);

        foreach ($bookings as $b) {
            $start = $b->starts_at->max($from);
            $end = $b->ends_at->min($to);
            if ($end->gt($start)) {
                $total += $start->diffInMinutes($end);
            }
        }

        return $total;
    }

    private function calculateAvailableMinutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $dayOfWeek = (int) $from->dayOfWeek;
        $workingHours = WorkingHour::query()
            ->where('day_of_week', $dayOfWeek)
            ->get();

        $total = 0;
        foreach ($workingHours as $wh) {
            [$sh, $sm] = explode(':', $wh->start_time);
            [$eh, $em] = explode(':', $wh->end_time);
            $start = $from->setTime((int) $sh, (int) $sm);
            $end = $from->setTime((int) $eh, (int) $em);
            if ($end->gt($start)) {
                $total += $start->diffInMinutes($end);
            }
        }

        return $total;
    }
}

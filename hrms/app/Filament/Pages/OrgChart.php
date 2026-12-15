<?php

namespace App\Filament\Pages;

use App\Models\Employee;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** ผังองค์กรจากสายอนุมัติ (manager_id / director_id — ตั้งที่หน่วยงาน ยกเว้นรายคนได้) — ดาวน์โหลดเป็น PDF ผ่านหน้าพิมพ์ A3 */
class OrgChart extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'ดูข้อมูล: พนักงาน';

    protected static ?string $navigationLabel = 'ผังองค์กร';

    protected static ?string $title = 'ผังองค์กร';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.org-chart';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->canAny(['employee.view', 'executive.view']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')->label('ดาวน์โหลด PDF')->icon('heroicon-o-arrow-down-tray')
                ->url(route('org-chart.print'), shouldOpenInNewTab: true),
        ];
    }

    /**
     * หัวผัง = กรรมการกำกับสายงาน (director_id) ของใครสักคน หรือหัวสายที่ไม่มีใครเหนือกว่า; คนอื่นอยู่ในสายของหัวผังตัวเอง แยกตามหน่วยงาน
     *
     * @return array{tops: Collection, unassigned: Collection, reports: Collection, total: int}
     */
    public static function tree(): array
    {
        $people = Employee::with(['department', 'position', 'manager', 'site'])->where('status', '!=', 'resigned')->orderBy('employee_code')->get();
        $reports = $people->pluck('manager_id')->filter()->countBy();
        // + หัวสายที่ไม่มีใครเหนือกว่า (มีลูกทีมแต่ตัวเองไม่มีผู้บังคับบัญชา)
        $topIds = $people->pluck('director_id')->filter()
            ->merge($people->filter(fn (Employee $e) => ! $e->manager_id && ! $e->director_id && $reports->has($e->id))->pluck('id'))
            ->unique()->sort()->values();
        $wingOf = fn (Employee $e) => $topIds->contains($e->id) ? null : ($e->director_id ?: ($topIds->contains($e->manager_id) ? $e->manager_id : null));

        $tops = $people->whereIn('id', $topIds)->values()->map(function (Employee $top) use ($people, $wingOf, $reports) {
            $wing = $people->filter(fn (Employee $e) => $wingOf($e) === $top->id);

            return [
                'employee' => $top,
                'count' => $wing->count(),
                'departments' => $wing->groupBy(fn (Employee $e) => $e->department?->name ?? 'ไม่ระบุหน่วยงาน')
                    // หัวหน้า (มีลูกทีม) ขึ้นก่อน
                    ->map(fn (Collection $c) => $c->sortBy(fn (Employee $e) => [$reports->has($e->id) ? 0 : 1, $e->employee_code])->values())
                    ->sortByDesc(fn (Collection $c) => $c->count()),
            ];
        });

        // ฝ่ายบริหารที่ไม่ได้กำกับสายงาน (หน่วยงานไม่ต้องสแกน) ไม่อยู่ในผัง — ผู้ใช้สั่ง 11 ธ.ค. 2569
        $unassigned = $people->filter(fn (Employee $e) => ! $topIds->contains($e->id) && ! $wingOf($e) && ($e->department?->requires_scan ?? true))->values();

        return ['tops' => $tops, 'unassigned' => $unassigned, 'reports' => $reports, 'total' => $tops->sum('count') + $tops->count()];
    }

    /** แบ่งคนในหน่วยงานเป็นแถวแนวตั้งละไม่เกิน $size คน (ใช้ในหน้าพิมพ์) */
    public static function chains(Collection $people, int $size = 9): Collection
    {
        return $people->chunk((int) ceil($people->count() / ceil($people->count() / $size)))->map->values();
    }
}

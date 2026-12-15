<?php

namespace App\Filament\Forms;

use Filament\Forms\Components\Field;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;

/** ช่องตัวกรองวันที่ในตาราง/ฟอร์มของ Filament — หน้าตาเดียวกับ <x-date-nav> ทุกหน้า */
class DateFilter extends Field
{
    protected string $view = 'filament.forms.date-filter';

    protected string $mode = 'range';

    protected bool $clearable = false;

    public function mode(string $mode): static
    {
        $this->mode = $mode;

        return $this;
    }

    public function clearable(bool $condition = true): static
    {
        $this->clearable = $condition;

        return $this;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function isClearable(): bool
    {
        return $this->clearable;
    }

    /** ตัวกรองช่วงวันที่ของตาราง: เริ่มที่เดือนนี้ ล้างได้ (ทุกวัน) */
    public static function rangeFilter(string $column): Filter
    {
        return Filter::make('date')->label('ช่วงวันที่')->columnSpan(['sm' => 2])
            ->schema([
                self::make('range')->label('ช่วงวันที่')->clearable()
                    ->default(['from' => now()->startOfMonth()->toDateString(), 'until' => now()->endOfMonth()->toDateString()]),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['range']['from'] ?? null, fn (Builder $q, $date) => $q->whereDate($column, '>=', $date))
                ->when($data['range']['until'] ?? null, fn (Builder $q, $date) => $q->whereDate($column, '<=', $date)));
    }

    /** ตัวกรองปี: $column เป็นวันที่ (whereYear) หรือคอลัมน์ปีตรง ๆ เมื่อ $isYearColumn */
    public static function yearFilter(string $column, bool $isYearColumn = false, bool $default = true): Filter
    {
        return Filter::make('year')->label('ปี')
            ->schema([self::make('value')->label('ปี')->mode('year')->clearable()->default($default ? now()->format('Y') : null)])
            ->query(fn (Builder $query, array $data) => $query->when(
                $data['value'] ?? null,
                fn (Builder $q, $year) => $isYearColumn ? $q->where($column, (int) $year) : $q->whereYear($column, (int) $year),
            ));
    }
}

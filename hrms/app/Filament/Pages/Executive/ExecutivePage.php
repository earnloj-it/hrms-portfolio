<?php

namespace App\Filament\Pages\Executive;

use App\Filament\Clusters\Executive;
use App\Services\ExecutiveStats;
use Filament\Pages\Page;

abstract class ExecutivePage extends Page
{
    public const MONTHS = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    protected static ?string $cluster = Executive::class;

    private ?ExecutiveStats $stats = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('executive.view') ?? false;
    }

    public function stats(): ExecutiveStats
    {
        return $this->stats ??= app(ExecutiveStats::class);
    }
}

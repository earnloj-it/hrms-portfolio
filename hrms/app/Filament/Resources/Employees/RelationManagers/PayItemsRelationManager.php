<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Models\PayItem;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** รายการรับประจำรายคน (ค่าตำแหน่ง ค่าครองชีพ ฯลฯ) — สิทธิ์เดียวกับเงินเดือน; รายการหักตั้งที่ช่องติ๊ก "รายการหัก" (App\Support\Deductions) */
class PayItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'payItems';

    protected static ?string $title = 'รายการรับประจำ (ค่าตำแหน่ง ค่าครองชีพ ฯลฯ)';

    protected static ?string $modelLabel = 'รายการ';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('salary.view');
    }

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('salary.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('pay_item_id')->label('รายการ')->required()->searchable()
                    ->options(fn () => PayItem::where('is_active', true)->where('side', 'income')->where('calc_type', '!=', 'auto')->orderBy('code')
                        ->get()->mapWithKeys(fn (PayItem $item) => [$item->id => "{$item->code} {$item->name}"])),
                TextInput::make('amount')->label('จำนวนเงินต่อเดือน (บาท)')->numeric()->required()->minValue(0)->step(0.01),
                DatePicker::make('effective_date')->label('เริ่ม')->native(false)->displayFormat('d/m/Y')->required()->default(now()),
                DatePicker::make('end_date')->label('สิ้นสุด')->native(false)->displayFormat('d/m/Y')->afterOrEqual('effective_date'),
                TextInput::make('note')->label('หมายเหตุ')->maxLength(255)->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('payItem'))
            ->columns([
                TextColumn::make('payItem.code')->label('รหัส'),
                TextColumn::make('payItem.name')->label('รายการ')
                    ->description(fn ($record) => PayItem::SIDES[$record->payItem->side] ?? null),
                TextColumn::make('amount')->label('ต่อเดือน')->numeric(2)->alignEnd(),
                TextColumn::make('effective_date')->label('เริ่ม')->date('d/m/Y'),
                TextColumn::make('end_date')->label('สิ้นสุด')->date('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('เพิ่มรายการ')->after(fn ($livewire) => $livewire->dispatch('pay-changed')),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($livewire) => $livewire->dispatch('pay-changed')),
                DeleteAction::make()->after(fn ($livewire) => $livewire->dispatch('pay-changed')),
            ]);
    }
}

<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** ประวัติเงินเดือน — เห็น/แก้ได้เฉพาะผู้มีสิทธิ์ salary.* (HR ทั่วไปมองไม่เห็นแท็บนี้) */
class SalariesRelationManager extends RelationManager
{
    protected static string $relationship = 'salaries';

    protected static ?string $title = 'เงินเดือน/ค่าจ้าง';

    protected static ?string $modelLabel = 'อัตราเงินเดือน';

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
                DatePicker::make('effective_date')->label('มีผลตั้งแต่')->native(false)->displayFormat('d/m/Y')->required()->default(now()),
                TextInput::make('base_salary')->label('เงินเดือน/ค่าจ้างเหมา (บาท)')->numeric()->required()->minValue(0)->step(0.01),
                TextInput::make('note')->label('หมายเหตุ')->maxLength(255)->columnSpanFull()->placeholder('เช่น ปรับประจำปี, เลื่อนตำแหน่ง'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_date', 'desc')
            ->columns([
                TextColumn::make('effective_date')->label('มีผลตั้งแต่')->date('d/m/Y'),
                TextColumn::make('base_salary')->label('เงินเดือน (บาท)')->numeric(2)->alignEnd(),
                TextColumn::make('note')->label('หมายเหตุ')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('เพิ่มอัตราใหม่')->after(fn ($livewire) => $livewire->dispatch('pay-changed'))
                    ->mutateDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()]),
            ])
            ->recordActions([
                EditAction::make()->after(fn ($livewire) => $livewire->dispatch('pay-changed')),
                DeleteAction::make()->after(fn ($livewire) => $livewire->dispatch('pay-changed')),
            ]);
    }
}

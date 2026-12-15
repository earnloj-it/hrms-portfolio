<?php

namespace App\Filament\Resources\WarningLetters\Tables;

use App\Filament\Forms\DateFilter;
use App\Models\WarningLetter;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WarningLettersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('employee.first_name')->label('พนักงาน')
                    ->formatStateUsing(fn (WarningLetter $record) => $record->employee?->full_name)
                    ->description(fn (WarningLetter $record) => $record->employee?->employee_code)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn (Builder $q) => $q
                        ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('nickname', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%"))),
                TextColumn::make('category')->label('เรื่อง')
                    ->formatStateUsing(fn (WarningLetter $record) => $record->title)
                    ->description(fn (WarningLetter $record) => $record->late_minutes ? "สายสะสม {$record->late_minutes} นาที" : null),
                TextColumn::make('year')->label('ปี')->formatStateUsing(fn ($state) => $state + 543)->sortable(),
                TextColumn::make('kind')->label('ประเภท')->formatStateUsing(fn (string $state) => WarningLetter::KINDS[$state] ?? $state),
                TextColumn::make('issued_date')->label('วันที่ออก')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('status')->label('สถานะ')->badge()
                    ->formatStateUsing(fn (string $state) => WarningLetter::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['pending' => 'warning', 'issued' => 'danger', 'cancelled' => 'gray'][$state] ?? 'gray')
                    ->description(fn (WarningLetter $record) => $record->is_auto ? 'ระบบเสนอจากเวลาสแกน' : null),
            ])
            ->filters([
                DateFilter::yearFilter('year', isYearColumn: true),
                SelectFilter::make('status')->label('สถานะ')->options(WarningLetter::STATUSES),
                SelectFilter::make('category')->label('เรื่อง')->options(WarningLetter::CATEGORIES),
            ], layout: FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->recordActions([
                Action::make('issue')->label('ออกใบเตือน')->icon('heroicon-o-check')->color('danger')
                    ->visible(fn (WarningLetter $record) => $record->status === 'pending' && auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->modalDescription('ยืนยันว่าออกใบเตือนเป็นลายลักษณ์อักษรให้พนักงานแล้ว — มีผลต่อการพิจารณาโบนัส')
                    ->action(fn (WarningLetter $record) => $record->update(['status' => 'issued', 'issued_date' => $record->issued_date ?? today()])),
                Action::make('cancel')->label('ยกเลิก')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (WarningLetter $record) => $record->status !== 'cancelled' && auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->action(fn (WarningLetter $record) => $record->update(['status' => 'cancelled'])),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}

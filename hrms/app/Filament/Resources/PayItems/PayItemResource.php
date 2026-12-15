<?php

namespace App\Filament\Resources\PayItems;

use App\Filament\Resources\PayItems\Pages\CreatePayItem;
use App\Filament\Resources\PayItems\Pages\EditPayItem;
use App\Filament\Resources\PayItems\Pages\ListPayItems;
use App\Filament\Resources\PayItems\Schemas\PayItemForm;
use App\Filament\Resources\PayItems\Tables\PayItemsTable;
use App\Models\PayItem;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PayItemResource extends Resource
{
    protected static ?string $model = PayItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    // ระบบไม่ทำเงินเดือน (แบบหน้าจอ ธ.ค. 2569): ซ่อนจากเมนู เก็บหน้าและข้อมูลไว้ — เปิดด้วย URL ได้เฉพาะผู้มีสิทธิ์เดิม
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'รายการรับ–หัก';

    protected static ?string $pluralModelLabel = 'รายการรับ–หัก';

    public static function form(Schema $schema): Schema
    {
        return PayItemForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PayItemsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayItems::route('/'),
            'create' => CreatePayItem::route('/create'),
            'edit' => EditPayItem::route('/{record}/edit'),
        ];
    }
}

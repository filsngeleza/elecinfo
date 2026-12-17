<?php

namespace App\Filament\Resources\StockCountResource\Pages;

use App\Filament\Resources\StockCountResource;
use App\Models\StockLocation;
use App\Services\StockCountService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateStockCount extends CreateRecord
{
    protected static string $resource = StockCountResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(StockCountService::class)->open(StockLocation::query()->findOrFail($data['stock_location_id']), auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->title(collect($e->errors())->flatten()->first())->danger()->send();
            $this->halt();
        }
    }

    protected function getRedirectUrl(): string
    {
        return StockCountResource::hasPage('view') ? StockCountResource::getUrl('view', ['record' => $this->record]) : StockCountResource::getUrl('index');
    }
}

<?php

namespace App\Filament\Resources\ProductReviewResource\Pages;

use App\Filament\Concerns\ExportsExcel;
use App\Filament\Resources\ProductReviewResource;
use Filament\Resources\Pages\ListRecords;

class ListProductReviews extends ListRecords
{
    use ExportsExcel;

    protected static string $resource = ProductReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}

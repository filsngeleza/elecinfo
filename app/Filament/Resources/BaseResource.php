<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\ChecksPermissions;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Illuminate\Support\Str;

/** Ressource de base : contrôle par permission et pages déduites des classes générées. */
abstract class BaseResource extends Resource
{
    use ChecksPermissions;

    protected static ?string $viewPermission = null;

    protected static ?string $managePermission = null;

    protected static ?string $deletePermission = null;

    public static function getPages(): array
    {
        $short = class_basename(static::class);
        $model = Str::beforeLast($short, 'Resource');
        $ns = static::class.'\\Pages\\';
        $pages = [];
        if (class_exists($c = $ns.'List'.$model.'s')) {
            $pages['index'] = $c::route('/');
        }
        if (class_exists($c = $ns.'Create'.$model)) {
            $pages['create'] = $c::route('/create');
        }
        if (class_exists($c = $ns.'View'.$model)) {
            $pages['view'] = $c::route('/{record}');
        }
        if (class_exists($c = $ns.'Edit'.$model)) {
            $pages['edit'] = $c::route('/{record}/edit');
        }

        return $pages;
    }

    public static function editHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    public static function viewHeaderActions(): array
    {
        return [EditAction::make()];
    }
}

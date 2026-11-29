<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\Actions\DeactivateAction;
use App\Filament\Resources\Users\Actions\DeletePermanentlyAction;
use App\Filament\Resources\Users\Actions\ImpersonateAction;
use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ImpersonateAction::make(),
            DeactivateAction::make(),
            DeletePermanentlyAction::make(),
        ];
    }
}

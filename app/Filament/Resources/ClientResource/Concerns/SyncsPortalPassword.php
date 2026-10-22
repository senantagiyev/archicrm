<?php

namespace App\Filament\Resources\ClientResource\Concerns;

use App\Filament\Resources\ClientResource;

/**
 * Müştəri formasındakı «Portal şifrəsi» sahəsini portal hesabına çevirir.
 *
 * Sahə `Client`-in sütunu deyil (`dehydrated(false)`), ona görə yaratma/saxlama
 * hook-undan `$this->data` ilə oxunur. Məntiq `ClientResource::applyPortalPassword()`-dədir —
 * layihə formasındakı «Yeni müştəri» pəncərəsi də onu işlədir.
 */
trait SyncsPortalPassword
{
    protected function syncPortalPassword(): void
    {
        ClientResource::applyPortalPassword($this->getRecord(), (string) ($this->data['portal_password'] ?? ''));
    }
}

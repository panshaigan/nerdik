<?php

declare(strict_types=1);

namespace App\Support\Console;

use NotificationChannels\WebPush\VapidKeysGenerateCommand;

final class GenerateVapidKeysCommand extends VapidKeysGenerateCommand
{
    /**
     * @param  array{'publicKey': string, 'privateKey': string}  $keys
     */
    protected function setKeysInEnvironmentFile(array $keys): bool
    {
        if (! $this->environmentFileIsWritable()) {
            $this->warn('No writable .env file in this container (normal on production/staging stacks).');
            $this->displayGeneratedKeys($keys);
            $this->newLine();
            $this->line('Add these to the server host .env (see VITE_VAPID_PUBLIC_KEY in .env.production.example), then run make reload-env.');

            return false;
        }

        return parent::setKeysInEnvironmentFile($keys);
    }

    /**
     * @param  array{'publicKey': string, 'privateKey': string}  $keys
     */
    private function displayGeneratedKeys(array $keys): void
    {
        $this->line('<comment>VAPID_PUBLIC_KEY='.$keys['publicKey'].'</comment>');
        $this->line('<comment>VAPID_PRIVATE_KEY='.$keys['privateKey'].'</comment>');
    }

    private function environmentFileIsWritable(): bool
    {
        $path = $this->laravel->environmentFilePath();

        return is_file($path) && is_readable($path) && is_writable($path);
    }
}

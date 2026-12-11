<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Activities\ActivityExternalFormUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ActivityExternalFormUrlRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail(__('ui.activities.external_form_url_invalid'));

            return;
        }

        $normalized = ActivityExternalFormUrl::normalizeStored($value);
        if ($normalized === null || ! ActivityExternalFormUrl::isAllowedHostUrl($normalized)) {
            $fail(__('ui.activities.external_form_url_invalid'));
        }
    }
}

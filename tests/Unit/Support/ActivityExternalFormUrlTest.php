<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\Activities\ActivityExternalFormUrl;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ActivityExternalFormUrlTest extends TestCase
{
    private const MICROSOFT_FORM = 'https://forms.cloud.microsoft/Pages/ResponsePage.aspx?id=test-form-id&route=shorturl';

    private const GOOGLE_FORM = 'https://docs.google.com/forms/d/e/1FAIpQLSc-example/viewform';

    #[Test]
    public function test_is_allowed_accepts_microsoft_and_google_form_urls(): void
    {
        $this->assertTrue(ActivityExternalFormUrl::isAllowedHostUrl(self::MICROSOFT_FORM));
        $this->assertTrue(ActivityExternalFormUrl::isAllowedHostUrl(self::GOOGLE_FORM));
    }

    #[Test]
    public function test_is_allowed_rejects_short_links_and_plain_http(): void
    {
        $this->assertFalse(ActivityExternalFormUrl::isAllowedHostUrl('https://forms.gle/abc'));
        $this->assertFalse(ActivityExternalFormUrl::isAllowedHostUrl('http://forms.cloud.microsoft/Pages/ResponsePage.aspx?id=x'));
        $this->assertFalse(ActivityExternalFormUrl::isAllowedHostUrl('https://example.com/forms/1'));
    }

    #[Test]
    public function test_embed_url_appends_provider_embed_flags(): void
    {
        $microsoft = ActivityExternalFormUrl::embedUrl(self::MICROSOFT_FORM);
        $this->assertStringContainsString('embed=true', $microsoft);
        $this->assertStringNotContainsString('route=shorturl', $microsoft);

        $google = ActivityExternalFormUrl::embedUrl(self::GOOGLE_FORM);
        $this->assertStringContainsString('embedded=true', $google);
    }
}

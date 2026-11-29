<?php

namespace Tests\Unit;

use App\Support\AppUrl;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class AppUrlTest extends TestCase
{
    public function test_normalizes_valid_and_malformed_app_urls_safely(): void
    {
        $railwayUrl = 'https://ai-website-builder-production-d10a9557.up.railway.app';

        $this->assertSame($railwayUrl, AppUrl::normalize($railwayUrl));
        $this->assertSame($railwayUrl, AppUrl::normalize($railwayUrl.'/'));
        $this->assertSame($railwayUrl, AppUrl::normalize(' "'.$railwayUrl.'" '));
        $this->assertSame($railwayUrl, AppUrl::normalize("\u{FEFF}\u{200B} {$railwayUrl} "));
        $this->assertSame($railwayUrl, AppUrl::normalize('APP_URL='.$railwayUrl));
        $this->assertSame($railwayUrl, AppUrl::normalize('"APP_URL='.$railwayUrl.'"'));
        $this->assertSame($railwayUrl, AppUrl::normalize('https ://ai-website-builder-production-d10a9557.up.railway.app'));
        $this->assertSame($railwayUrl, AppUrl::normalize('ai-website-builder-production-d10a9557.up.railway.app'));
        $this->assertSame('http://localhost:8000', AppUrl::normalize('localhost:8000'));
        $this->assertSame('http://127.0.0.1:8000', AppUrl::normalize('127.0.0.1:8000'));
        $this->assertSame('http://localhost', AppUrl::normalize(''));
        $this->assertSame('http://localhost', AppUrl::normalize(null));
        $this->assertSame('http://localhost', AppUrl::normalize('${{RAILWAY_PUBLIC_DOMAIN}}:8000'));
        $this->assertSame('http://localhost', AppUrl::normalize('ftp://example.com'));

        foreach ([
            $railwayUrl,
            ' "'.$railwayUrl.'" ',
            "\u{FEFF}\u{200B}{$railwayUrl}",
            'APP_URL='.$railwayUrl,
            'https ://ai-website-builder-production-d10a9557.up.railway.app',
            '${{RAILWAY_PUBLIC_DOMAIN}}:8000',
            '',
            null,
        ] as $candidate) {
            $request = Request::create(AppUrl::normalize($candidate));
            $this->assertNotEmpty($request->getSchemeAndHttpHost());
        }
    }
}

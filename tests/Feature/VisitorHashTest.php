<?php

use App\Helpers\AppHelper;

// The fixed value of the php-client rule test: the server-side fallback must hash exactly like the clients.
it('creates the same visitor hash as the clients', function (): void {
    config(['app.key' => 'base64:fixed-test-key']);

    expect(AppHelper::createVisitorHash('2026-12-01 10:00:00', '203.0.113.50', 'Mozilla/5.0 (Macintosh)'))
        ->toBe('a1f61d33f4153f43f79c0a0fdd6a5690');
});

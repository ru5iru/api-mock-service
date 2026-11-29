<?php

namespace Tests\Feature;

use App\Services\Callbacks\CallbackDelivery;
use InvalidArgumentException;
use Tests\TestCase;

final class CallbackUrlValidationTest extends TestCase
{
    private CallbackDelivery $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->delivery = app(CallbackDelivery::class);
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function assertBlocked(string $url): void
    {
        try {
            $this->delivery->validateUrl($url);
            self::fail("Expected validateUrl() to throw InvalidArgumentException for: {$url}");
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    private function assertAllowed(string $url): void
    {
        $this->delivery->validateUrl($url); // must not throw
        self::assertTrue(true);
    }

    // ── Blocked: private / reserved IPv4 ─────────────────────────────────

    public function test_private_ipv4_class_a_is_blocked(): void
    {
        $this->assertBlocked('http://10.0.0.1/hook');
    }

    public function test_private_ipv4_class_b_is_blocked(): void
    {
        $this->assertBlocked('https://172.16.0.1/hook');
    }

    public function test_private_ipv4_class_c_is_blocked(): void
    {
        $this->assertBlocked('https://192.168.1.1/hook');
    }

    public function test_loopback_ipv4_is_blocked(): void
    {
        $this->assertBlocked('http://127.0.0.1/hook');
    }

    public function test_loopback_ipv4_with_port_is_blocked(): void
    {
        $this->assertBlocked('http://127.0.0.1:9999/hook');
    }

    // ── Blocked: IPv6 URL-notation (were bypassed before the R2-07 fix) ──

    public function test_ipv6_loopback_bracket_notation_is_blocked(): void
    {
        $this->assertBlocked('http://[::1]/hook');
    }

    public function test_ipv6_unique_local_fc00_bracket_notation_is_blocked(): void
    {
        $this->assertBlocked('http://[fc00::1]/hook');
    }

    public function test_ipv6_unique_local_fd_prefix_bracket_notation_is_blocked(): void
    {
        $this->assertBlocked('http://[fd12:3456:789a::1]/hook');
    }

    // ── Allowed: public addresses ─────────────────────────────────────────

    public function test_public_https_hostname_passes(): void
    {
        $this->assertAllowed('https://hooks.example.com/endpoint');
    }

    public function test_public_http_hostname_passes(): void
    {
        $this->assertAllowed('http://hooks.example.com/endpoint');
    }

    public function test_public_ipv4_passes(): void
    {
        // 203.0.113.0/24 is TEST-NET-3 (documentation); PHP does not block it
        // with FILTER_FLAG_NO_RES_RANGE (verified against PHP 8.3).
        $this->assertAllowed('https://203.0.113.5/hook');
    }

    // ── Hostname targets — documented scope limit ─────────────────────────

    /**
     * Hostname-based targets are NOT DNS-resolved by design.
     * Egress firewall rules are the stated control for hostname-based SSRF.
     *
     * @see CallbackDelivery::validateUrl() inline comment
     */
    public function test_internal_hostname_passes_documented_scope_limit(): void
    {
        $this->assertAllowed('https://internal.corp/hook');
    }

    // ── Malformed inputs ─────────────────────────────────────────────────

    public function test_bare_string_is_rejected(): void
    {
        $this->assertBlocked('not-a-url');
    }

    public function test_empty_string_is_rejected(): void
    {
        $this->assertBlocked('');
    }

    public function test_javascript_scheme_is_rejected(): void
    {
        $this->assertBlocked('javascript:alert(1)');
    }

    public function test_file_scheme_is_rejected(): void
    {
        $this->assertBlocked('file:///etc/passwd');
    }
}

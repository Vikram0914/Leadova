<?php

namespace Tests\Unit;

use App\Services\Discovery\Contactability;
use PHPUnit\Framework\TestCase;

final class ContactabilityTest extends TestCase
{
    public function test_indian_phone_format_is_checked_without_claiming_line_is_active(): void
    {
        $scorer = new Contactability();
        $this->assertTrue($scorer->validPhone('+91 98765 43210'));
        $this->assertFalse($scorer->validPhone('1234'));
        $this->assertFalse($scorer->validPhone('not a phone'));
        $this->assertTrue($scorer->validMobile('+91 98765 43210'));
        $this->assertFalse($scorer->validMobile('044 2345 6789'));
        $this->assertFalse($scorer->validMobile('1234'));
    }
}

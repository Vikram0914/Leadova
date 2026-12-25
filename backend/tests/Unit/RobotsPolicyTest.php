<?php

namespace Tests\Unit;

use App\Services\Discovery\RobotsPolicy;
use PHPUnit\Framework\TestCase;

final class RobotsPolicyTest extends TestCase
{
    public function test_specific_agent_rules_and_longest_allow_win(): void
    {
        $policy = new RobotsPolicy();
        $robots = "User-agent: *\nDisallow: /\nUser-agent: LeadovaBot\nDisallow: /private\nAllow: /private/contact\n";
        $this->assertTrue($policy->allows($robots, 'https://example.test/contact'));
        $this->assertFalse($policy->allows($robots, 'https://example.test/private/people'));
        $this->assertTrue($policy->allows($robots, 'https://example.test/private/contact'));
    }
}

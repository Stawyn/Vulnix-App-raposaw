<?php

namespace Tests\Unit;

use App\Services\Backend\BackendPortReclaimer;
use Tests\TestCase;

class BackendPortReclaimerTest extends TestCase
{
    public function test_parse_netstat_extracts_all_listening_pids_on_port(): void
    {
        $output = <<<TXT
  TCP    127.0.0.1:8001         0.0.0.0:0              LISTENING       4242
  TCP    0.0.0.0:8001           0.0.0.0:0              LISTENING       9999
TXT;

        $reclaimer = new BackendPortReclaimer();
        $pids = $reclaimer->parseNetstatListeningPids($output, 8001);

        $this->assertEqualsCanonicalizing([4242, 9999], $pids);
    }

    public function test_parse_netstat_extracts_pid_for_zero_bind_address(): void
    {
        $output = "  TCP    0.0.0.0:8001           0.0.0.0:0              LISTENING       5555\n";

        $reclaimer = new BackendPortReclaimer();
        $pids = $reclaimer->parseNetstatListeningPids($output, 8001);

        $this->assertSame([5555], $pids);
    }

    public function test_parse_netstat_ignores_non_listening_rows(): void
    {
        $output = "  TCP    127.0.0.1:8001         127.0.0.1:54321        ESTABLISHED     1111\n";

        $reclaimer = new BackendPortReclaimer();
        $pids = $reclaimer->parseNetstatListeningPids($output, 8001);

        $this->assertSame([], $pids);
    }
}

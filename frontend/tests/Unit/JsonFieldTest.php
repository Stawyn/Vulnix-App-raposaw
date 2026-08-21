<?php

namespace Tests\Unit;

use App\Support\JsonField;
use PHPUnit\Framework\TestCase;

class JsonFieldTest extends TestCase
{
    public function test_object_accepts_array_from_eloquent_cast(): void
    {
        $result = JsonField::object(['is_cdn' => true, 'cdn_name' => 'Cloudflare']);

        $this->assertIsObject($result);
        $this->assertTrue($result->is_cdn);
        $this->assertSame('Cloudflare', $result->cdn_name);
    }

    public function test_object_accepts_json_string(): void
    {
        $result = JsonField::object('{"protocol":"tcp"}');

        $this->assertIsObject($result);
        $this->assertSame('tcp', $result->protocol);
    }
}

<?php
namespace Oslo\Tests;

use Oslo\Http\Request;
use Oslo\Security\FormGuard;

final class FormGuardTest extends TestCase
{
    /** A signature starting "e1…" made PHP read "1700000000.e1" as 17000000000. */
    public function test_a_signature_that_looks_like_an_exponent_is_still_accepted(): void
    {
        $time = time() - 100000;
        while (!preg_match('/\.e\d/', FormGuard::stamp($this->config, $time))) {
            $time++;
        }
        $request = new Request('POST', '/x', post: ['started_at' => FormGuard::stamp($this->config, $time), 'website' => '']);
        $this->assertTrue(FormGuard::passes($this->config, $request));
    }
}

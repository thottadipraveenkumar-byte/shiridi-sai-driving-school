<?php

namespace Tests\Feature;

use Barryvdh\DomPDF\Facade\Pdf;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    public function test_home_renders_inertia_foundation_shell_with_kolkata_timezone(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->where('timezone', 'Asia/Kolkata')
            );
    }

    public function test_health_endpoint_responds_ok(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_dompdf_renders_minimal_pdf(): void
    {
        $pdf = Pdf::loadHTML('<h1>Milestone 0 PDF Check</h1>')->setPaper('a4', 'portrait');
        $output = $pdf->output();

        $this->assertStringStartsWith('%PDF-', $output);
    }
}

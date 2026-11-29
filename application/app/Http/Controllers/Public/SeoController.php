<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(Request $request): Response
    {
        $baseUrl = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');

        $staticPaths = [
            '/',
            '/about',
            '/courses',
            '/vehicles',
            '/gallery',
            '/blog',
            '/faqs',
            '/contact',
            '/privacy-policy',
        ];

        $urls = array_map(fn (string $path) => [
            'loc' => $baseUrl.$path,
            'priority' => $path === '/' ? '1.0' : '0.8',
        ], $staticPaths);

        $courses = Course::where('is_active', true)->orderBy('id')->get(['code', 'updated_at']);
        foreach ($courses as $course) {
            $urls[] = [
                'loc' => $baseUrl.'/courses/'.urlencode($course->code),
                'priority' => '0.8',
                'lastmod' => $course->updated_at?->toAtomString(),
            ];
        }

        $xml = view('seo.sitemap', ['urls' => $urls])->render();

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(Request $request): Response
    {
        if (config('security.noindex')) {
            $body = "User-agent: *\nDisallow: /\n";

            return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $baseUrl = rtrim(config('app.url') ?: $request->getSchemeAndHttpHost(), '/');
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /instructor',
            'Disallow: /student',
            'Disallow: /login',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /notifications',
            'Disallow: /webhooks',
            "Sitemap: {$baseUrl}/sitemap.xml",
            '',
        ];

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;

class ApiDocsController extends Controller
{
    public function __invoke(Request $request)
    {
        $path = storage_path('api-docs/api-docs.json');
        $spec = File::exists($path) ? json_decode(File::get($path), true) : null;

        return Inertia::render('Developers/ApiDocs', [
            'spec' => is_array($spec) ? [
                'paths' => $spec['paths'] ?? [],
                'components' => $spec['components'] ?? [],
                'tags' => $spec['tags'] ?? [],
            ] : null,
            'baseUrl' => rtrim($request->getSchemeAndHttpHost(), '/'),
            'workspaceName' => $request->user()->currentTeam?->name,
        ]);
    }
}

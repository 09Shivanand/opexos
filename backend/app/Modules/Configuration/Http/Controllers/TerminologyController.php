<?php

namespace App\Modules\Configuration\Http\Controllers;

use App\Modules\Configuration\Models\Terminology;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TerminologyController
{
    /** The workspace vocabulary: every documented key, with workspace overrides applied. */
    public function index(): JsonResponse
    {
        $rows = Terminology::query()->where('locale', 'en')->get()->keyBy('key');
        $out = [];
        foreach (Terminology::DEFAULTS as $key => [$one, $other]) {
            $row = $rows->get($key);
            $out[$key] = ['singular' => $row?->singular ?? $one, 'plural' => $row?->plural ?? $other, 'default_singular' => $one, 'default_plural' => $other, 'template_key' => $row?->template_key, 'is_customised' => (bool) $row?->is_customised];
        }

        return ApiResponse::ok($out);
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('configuration.manage'), 403);
        $data = $request->validate([
            'terms' => ['required', 'array'],
            'terms.*.key' => ['required', Rule::in(array_keys(Terminology::DEFAULTS))],
            'terms.*.singular' => ['required', 'string', 'max:80'],
            'terms.*.plural' => ['required', 'string', 'max:80'],
        ]);
        DB::transaction(function () use ($data) {
            foreach ($data['terms'] as $t) {
                $row = Terminology::query()->firstOrNew(['key' => $t['key'], 'locale' => 'en']);
                $row->fill(['singular' => $t['singular'], 'plural' => $t['plural'], 'is_customised' => true])->save();
            }
        });

        return $this->index();
    }
}

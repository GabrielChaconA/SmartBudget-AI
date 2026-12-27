<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateAiSettingsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Permiso de uso de la IA y los datos que solo el usuario conoce (ingreso, día de pago, deuda). */
class AiSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $row = DB::table('settings')->where('user_id', $request->user()->id)->first();

        return response()->json([
            'ai_enabled' => (bool) ($row->ai_enabled ?? true),
            'monthly_income' => (float) ($row->monthly_income ?? 0),
            'payday' => (int) ($row->payday ?? 15),
            'declared_debt' => (float) ($row->declared_debt ?? 0),
        ]);
    }

    public function update(UpdateAiSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();
        if ($data !== []) {
            $settings = DB::table('settings')->where('user_id', $request->user()->id);
            if ($settings->exists()) {
                $settings->update($data + ['updated_at' => now()]);
            } else {
                DB::table('settings')->insert($data + [
                    'user_id' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $this->show($request);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\GDriveAutoCutService;
use Illuminate\Http\Request;

class GDriveOAuthController extends Controller
{
    public function __invoke(Request $request, GDriveAutoCutService $autoCut)
    {
        $code = trim((string) $request->query('code', ''));

        if ($code === '') {
            return response('<h1>Login Google Drive gagal</h1><p>Kode OAuth tidak diterima.</p>', 422);
        }

        try {
            $autoCut->completeAuth($code, $request->query('state'));

            return response('<h1>Google Drive terhubung</h1><p>Token berhasil disimpan. Tab ini boleh ditutup, lalu kembali ke dashboard Angin Surga.</p>');
        } catch (\Throwable $throwable) {
            return response('<h1>Login Google Drive gagal</h1><p>'.e($throwable->getMessage()).'</p>', 500);
        }
    }
}

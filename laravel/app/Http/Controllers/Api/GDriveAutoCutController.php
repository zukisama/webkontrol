<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GDriveAutoCutService;
use Illuminate\Http\Request;

class GDriveAutoCutController extends Controller
{
    public function __construct(private readonly GDriveAutoCutService $autoCut)
    {
    }

    public function config()
    {
        return response()->json($this->autoCut->readConfig());
    }

    public function updateConfig(Request $request)
    {
        return response()->json([
            'message' => 'Config Auto Cut GDrive tersimpan.',
            'config' => $this->autoCut->writeConfig($request->all()),
        ]);
    }

    public function uploadTemplate(Request $request)
    {
        $request->validate([
            'template' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:20480'],
        ]);

        $file = $request->file('template');
        $directory = $this->autoCut->storagePath('gdrive-templates');

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $original) ?: 'intro-template';
        $filename = now()->format('Ymd-His').'-'.$safeName.'.'.$extension;

        $file->move($directory, $filename);

        return response()->json([
            'success' => true,
            'message' => 'Template intro dipilih.',
            'path' => $directory.DIRECTORY_SEPARATOR.$filename,
        ]);
    }

    public function browseLocalFolder(Request $request)
    {
        $request->validate([
            'initial_path' => ['nullable', 'string', 'max:1000'],
        ]);

        return response()->json($this->autoCut->startLocalFolderPicker($request->input('initial_path')));
    }

    public function localFolderResult()
    {
        return response()->json($this->autoCut->localFolderPickerResult());
    }

    public function status()
    {
        return response()->json($this->autoCut->status());
    }

    public function auth()
    {
        return response()->json($this->autoCut->startAuth());
    }

    public function folders(Request $request)
    {
        $tv = trim((string) $request->query('tv', ''));

        if ($tv === '') {
            return response()->json(['message' => 'TV wajib dipilih.'], 422);
        }

        return response()->json(['folders' => $this->autoCut->folders($tv)]);
    }

    public function start(Request $request)
    {
        return response()->json($this->autoCut->start($request->all()));
    }

    public function stop()
    {
        return response()->json($this->autoCut->stop());
    }

    public function clearHistory()
    {
        return response()->json($this->autoCut->clearHistory());
    }
}

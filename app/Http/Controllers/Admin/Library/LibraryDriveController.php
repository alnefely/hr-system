<?php

namespace App\Http\Controllers\Admin\Library;

use App\Http\Controllers\Controller;
use App\Services\Library\Drive\LibraryDriveService;
use App\Services\Library\LibraryException;
use App\Services\Library\LibraryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * إعدادات المكتبة وربط حساب Google Drive (library_settings).
 *
 * الربط: connect بيحوّل لصفحة موافقة جوجل ← جوجل بيرجع على callback
 * بكود ← بنبدّله بتوكن ونعمل الفولدر الرئيسي على درايف.
 */
class LibraryDriveController extends Controller
{
    private const STATE_KEY = 'library_drive_oauth_state';

    public function __construct(
        private LibraryDriveService $drive,
    ) {}

    public function index(LibraryService $library)
    {
        $connection = $this->drive->connection();
        $connection?->loadMissing('connector:id,name');

        return view('admin.library.settings', [
            'driver'      => config('library.driver'),
            'configured'  => $this->drive->client()->isConfigured(),
            'connection'  => $connection,
            'connected'   => $this->drive->isConnected(),
            'redirectUri' => $this->drive->client()->redirectUri(),
            'stats'       => $library->stats(),
        ]);
    }

    public function connect(Request $request)
    {
        if (! $this->drive->client()->isConfigured()) {
            return redirect()->route('admin.library.settings')->with('error', __('library.drive.not_configured'));
        }

        $state = Str::random(40);
        $request->session()->put(self::STATE_KEY, $state);

        return redirect()->away($this->drive->client()->authUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull(self::STATE_KEY);

        if ($request->filled('error')) {
            return redirect()->route('admin.library.settings')->with('error', __('library.drive.denied'));
        }

        if (! $expected || ! hash_equals($expected, (string) $request->input('state')) || ! $request->filled('code')) {
            return redirect()->route('admin.library.settings')->with('error', __('library.drive.invalid_state'));
        }

        try {
            $connection = $this->drive->complete((string) $request->input('code'), admin());
        } catch (LibraryException $e) {
            return redirect()->route('admin.library.settings')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.library.settings')
            ->with('success', __('library.drive.connected_as', ['email' => $connection->email ?: '—']));
    }

    public function disconnect()
    {
        $this->drive->disconnect();

        return redirect()->route('admin.library.settings')->with('success', __('library.drive.disconnected'));
    }
}

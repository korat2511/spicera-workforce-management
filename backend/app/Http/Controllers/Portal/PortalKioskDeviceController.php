<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterKioskDeviceRequest;
use App\Models\KioskDevice;
use App\Support\PortalContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PortalKioskDeviceController extends Controller
{
    public function index(): View
    {
        $business = PortalContext::resolve();

        $devices = KioskDevice::with('location')
            ->where('business_id', $business->id)
            ->orderByDesc('created_at')
            ->get();

        return view('portal.kiosk-devices.index', [
            'devices' => $devices,
            'locationOptions' => $business->locations()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(RegisterKioskDeviceRequest $request): RedirectResponse
    {
        $business = PortalContext::resolve();
        $token = KioskDevice::generateToken();

        KioskDevice::create([
            'business_id' => $business->id,
            'location_id' => $request->validated('location_id'),
            'name' => $request->validated('name'),
            'platform' => $request->validated('platform'),
            'model' => $request->validated('model'),
            'token_hash' => KioskDevice::hashToken($token),
        ]);

        // Only ever shown here — not retrievable again afterwards.
        return redirect()->route('portal.kiosk-devices.index')
            ->with('status', "Device registered. Token (copy it now, it won't be shown again): {$token}");
    }

    public function destroy(KioskDevice $kioskDevice): RedirectResponse
    {
        $business = PortalContext::resolve();

        abort_unless($kioskDevice->business_id === $business->id, 404);

        if ($kioskDevice->isRevoked()) {
            $kioskDevice->delete();

            return redirect()->route('portal.kiosk-devices.index')->with('status', 'Device deleted successfully.');
        }

        $kioskDevice->update(['revoked_at' => now()]);

        return redirect()->route('portal.kiosk-devices.index')->with('status', 'Device revoked successfully. Delete it again to remove it permanently.');
    }
}

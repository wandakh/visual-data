<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function profile(): View
    {
        return view('profile.show', ['title' => 'Profile']);
    }

    public function update_profile(Request $request): RedirectResponse
    {
        $user = User::findOrFail(Auth::id());

        // Diperbaiki: sebelumnya field Nama/Email di form cuma pakai
        // "placeholder" (teks bayangan, bukan value beneran), jadi kalau
        // user gak ngetik ulang, field-nya kekirim KOSONG dan update
        // di-skip diam-diam (kelihatan kayak gak ngapa-ngapain). Sekarang
        // field udah keisi value asli, dan validasi 'required' mastiin
        // gak ada yang kekirim kosong.
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'images' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
        ]);

        $newEmail = strtolower(trim($validated['email']));
        if ($user->isProtectedDemoAccount() && $newEmail !== strtolower((string) $user->email)) {
            return redirect('/profile')->with('error', 'Email akun demo tidak dapat diubah pada mode demo.');
        }

        $user->name = $validated['name'];
        $user->email = $newEmail;

        if ($request->hasFile('images')) {
            $oldImage = $user->image;
            $image = $request->file('images');
            $extension = $image->extension() ?: 'jpg';
            $filename = 'profile_'.$user->id.'_'.Str::random(10).'.'.$extension;
            $storedPath = Storage::disk('public')->putFileAs('profile-photos', $image, $filename);

            if ($storedPath) {
                $user->image = $storedPath;

                if ($oldImage) {
                    if (str_starts_with($oldImage, 'profile-photos/')) {
                        Storage::disk('public')->delete($oldImage);
                    } else {
                        $legacyPath = public_path('images/'.basename($oldImage));
                        if (File::isFile($legacyPath)) {
                            File::delete($legacyPath);
                        }
                    }
                }
            }
        }

        $user->save();

        return redirect('/profile')->with('success', 'Profile berhasil diupdate');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = User::findOrFail(Auth::id());

        if ($user->isProtectedDemoAccount()) {
            return redirect()->route('profile')->with('error', 'Password akun demo tidak dapat diubah pada mode demo.');
        }

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user->update(['password' => $validated['password']]);

        $request->session()->regenerate();

        UserActivityLog::record(
            'password_changed',
            $user->id,
            "{$user->name} mengubah password akunnya sendiri"
        );

        return redirect()->route('profile')->with('success', 'Password berhasil diubah');
    }
}

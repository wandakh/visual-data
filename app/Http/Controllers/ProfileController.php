<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
            'email' => 'required|email|unique:users,email,' . $user->id,
            'images' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
        ]);

        $user->name = $validated['name'];
        $user->email = strtolower(trim($validated['email']));

        if ($request->hasFile('images')) {
            $oldImage = $user->image;
            $image = $request->file('images');
            $extension = $image->extension() ?: 'jpg';
            $filename = 'profile_' . $user->id . '_' . Str::random(10) . '.' . $extension;
            $storedPath = Storage::disk('public')->putFileAs('profile-photos', $image, $filename);

            if ($storedPath) {
                $user->image = $storedPath;

                if ($oldImage) {
                    if (str_starts_with($oldImage, 'profile-photos/')) {
                        Storage::disk('public')->delete($oldImage);
                    } else {
                        $legacyPath = public_path('images/' . basename($oldImage));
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
}

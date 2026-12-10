<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Images pasted/dropped into the text editor → public/uploads/editor/YYYY/MM/… */
class UploadController extends Controller
{
    public function image(Request $request)
    {
        $request->validate(['file' => 'required|file|image|mimes:jpg,jpeg,png,webp,gif|max:10240']);
        $file = $request->file('file');
        $dir = 'uploads/editor/' . now()->format('Y/m');
        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'image';
        $name = Str::limit($name, 60, '') . '-' . Str::lower(Str::random(6)) . '.' . strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $file->move(public_path($dir), $name);

        return response()->json(['location' => '/' . $dir . '/' . $name]);
    }
}

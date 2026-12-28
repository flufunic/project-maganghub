<?php

namespace App\Http\Controllers;

use App\Models\Jabatan;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserController extends Controller
{
    private const PLANTS = ['SC1', 'SC2', 'KIIC', 'Sunter'];

    public function index()
    {
        return Inertia::render('Users/Index', [
            'users' => User::orderBy('name')->get([
                'id', 'name', 'role', 'jabatan_id', 'plant', 'is_active', 'menu_akses', 'last_login_at',
            ]),
            'jabatans' => Jabatan::orderBy('id')->get(['id', 'nama', 'role', 'menu_akses']),
            'plants' => self::PLANTS,
            'menus' => collect(config('menu'))->map(fn ($m, $key) => [
                'key' => $key, 'label' => $m['label'], 'grup' => $m['grup'],
            ])->values(),
        ]);
    }

    public function store(Request $request)
    {
        User::create($this->validasi($request) + ['email' => Str::uuid() . '@lokal.invalid']);

        return back()->with('success', 'User ditambahkan.');
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validasi($request, $user);

        if ($user->is($request->user()) && ($data['role'] !== 'pimpinan' || !$data['is_active']
            || !in_array('users', $data['menu_akses'], true))) {
            return back()->withErrors(['umum' => 'Akun sendiri harus tetap SPV, aktif, dan punya akses Manajemen User.']);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return back()->with('success', 'User diperbarui.');
    }

    public function destroy(Request $request, string $id)
    {
        $user = User::find($id);

        if (!$user) {
            return to_route('users.index', status: 303)->withErrors(['umum' => 'User itu sudah tidak ada. Muat ulang halaman.']);
        }

        if ($user->is($request->user())) {
            return to_route('users.index', status: 303)->withErrors(['umum' => 'Akun sendiri tidak bisa dihapus.']);
        }

        try {
            $user->delete();
        } catch (QueryException) {
            return to_route('users.index', status: 303)->withErrors(['umum' => 'User masih punya riwayat data. Nonaktifkan saja.']);
        }

        return to_route('users.index', status: 303)->with('success', 'User dihapus.');
    }

    public function storeJabatan(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:50', 'unique:jabatans,nama'],
            'menu_akses' => ['required', 'array', 'min:1'],
            'menu_akses.*' => [Rule::in(array_keys(config('menu')))],
        ]);

        // centang salah satu menu pimpinan = bisa approve seperti SPV
        $pimpinan = collect($data['menu_akses'])
            ->contains(fn ($key) => config("menu.$key.grup") === 'pimpinan');

        Jabatan::create($data + ['role' => $pimpinan ? 'pimpinan' : 'admin']);

        return back()->with('success', 'Role ditambahkan.');
    }

    public function destroyJabatan(string $id)
    {
        $jabatan = Jabatan::find($id);

        if (!$jabatan) {
            return to_route('users.index', status: 303)->withErrors(['umum' => 'Role itu sudah tidak ada. Muat ulang halaman.']);
        }

        if (User::where('jabatan_id', $jabatan->id)->exists()
            || Jabatan::where('role', $jabatan->role)->count() === 1) {
            return to_route('users.index', status: 303)->withErrors(['umum' => 'Role masih dipakai, atau satu-satunya di tingkat aksesnya.']);
        }

        $jabatan->delete();

        return to_route('users.index', status: 303)->with('success', 'Role dihapus.');
    }

    private function validasi(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('users', 'name')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'jabatan_id' => ['required', 'exists:jabatans,id'],
            'plant' => ['required', Rule::in(self::PLANTS)],
            'is_active' => ['required', 'boolean'],
            'menu_akses' => ['present', 'array'],
            'menu_akses.*' => [Rule::in(array_keys(config('menu')))],
        ]);

        // tingkat akses (admin/pimpinan) mengikuti role yang dipilih
        $data['role'] = Jabatan::findOrFail($data['jabatan_id'])->role;

        return $data;
    }
}
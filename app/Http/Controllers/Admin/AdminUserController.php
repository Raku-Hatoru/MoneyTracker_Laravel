<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UserProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly UserProvisioningService $provisioningService,
    ) {}

    public function dashboard(): View
    {
        $totalUsers = User::where('role', 'user')->count();
        $activeUsers = User::where('role', 'user')->where('is_active', true)->count();
        $inactiveUsers = User::where('role', 'user')->where('is_active', false)->count();
        $totalAdmins = User::where('role', 'admin')->count();
        $totalTransactions = Transaction::count();
        $todayTransactions = Transaction::whereDate('transaction_date', today())->count();

        $recentUsers = User::with('wallets')
            ->where('role', 'user')
            ->latest()
            ->take(5)
            ->get();

        $recentTransactions = Transaction::with(['user', 'wallet', 'destinationWallet', 'category'])
            ->latest('transaction_date')
            ->latest('id')
            ->take(8)
            ->get();

        return view('admin.dashboard', [
            'totalUsers' => $totalUsers,
            'activeUsers' => $activeUsers,
            'inactiveUsers' => $inactiveUsers,
            'totalAdmins' => $totalAdmins,
            'totalTransactions' => $totalTransactions,
            'todayTransactions' => $todayTransactions,
            'recentUsers' => $recentUsers,
            'recentTransactions' => $recentTransactions,
        ]);
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');

        $usersQuery = User::with('wallets')
            ->where('role', 'user')
            ->latest();

        if ($search !== '') {
            $usersQuery->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $usersQuery->where('is_active', true);
        } elseif ($status === 'inactive') {
            $usersQuery->where('is_active', false);
        }

        return view('admin.users.index', [
            'users' => $usersQuery->paginate(10)->withQueryString(),
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'bank_initial_balance' => ['nullable', 'integer', 'min:0'],
            'cash_initial_balance' => ['nullable', 'integer', 'min:0'],
        ]);

        $bankBalance = (int) ($validated['bank_initial_balance'] ?? 0);
        $cashBalance = (int) ($validated['cash_initial_balance'] ?? 0);

        $user = DB::transaction(function () use ($validated, $bankBalance, $cashBalance): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'user',
                'is_active' => true,
            ]);

            $this->provisioningService->provisionDefaults($user, $bankBalance, $cashBalance);

            return $user;
        });

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Akun {$user->name} berhasil dibuat beserta dompet Bank & Tunai dan 6 kategori dasar.");
    }

    public function edit(User $user): View
    {
        abort_if($user->isAdmin(), 404);

        $user->load(['wallets', 'categories']);

        return view('admin.users.edit', [
            'user' => $user,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isAdmin(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        return redirect()
            ->route('admin.users.edit', $user)
            ->with('status', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isAdmin(), 404);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update([
            'password' => $validated['password'],
        ]);

        $user->tokens()->delete();

        return redirect()
            ->route('admin.users.edit', $user)
            ->with('status', "Kata sandi {$user->name} berhasil direset dan seluruh token sesi dicabut.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isAdmin() || $user->id === $request->user()?->id, 403);

        $newStatus = ! $user->is_active;
        $user->update(['is_active' => $newStatus]);

        if (! $newStatus) {
            $user->tokens()->delete();
        }

        $label = $newStatus ? 'diaktifkan' : 'dinonaktifkan & seluruh token dicabut';

        return back()->with('status', "Akun {$user->name} berhasil {$label}.");
    }
}

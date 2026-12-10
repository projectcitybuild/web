<?php

namespace App\Http\Controllers\Admin\Manage\Accounts;

use App\Core\Rules\DiscourseUsernameRule;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Domains\Registration\UseCases\CreateUnactivatedAccount;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\Admin\SortsAdminLists;
use App\Http\Controllers\WebController;
use App\Http\Data\AdminAccountData;
use App\Http\Filters\EqualFilter;
use App\Http\Filters\LikeFilter;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Pipeline;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AccountController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;
    use SortsAdminLists;

    public function index(Request $request)
    {
        $this->requires(WebManagePermission::ACCOUNTS_VIEW);

        $canViewEmail = $this->can(WebManagePermission::ACCOUNTS_VIEW_EMAIL);

        $sortableColumns = [
            'id' => 'id',
            'username' => 'username',
            'activated' => 'activated',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
        if ($canViewEmail) {
            $sortableColumns['email'] = 'email';
        }
        $sortState = $this->adminListSortState($request, $sortableColumns);

        $accounts = function () use ($request, $sortableColumns, $sortState) {
            $hasPlayer = $request->query->get('has_player');
            $query = Account::query();

            if ($hasPlayer === '1') {
                $query->has('minecraftAccount');
            } elseif ($hasPlayer === '0') {
                $query->doesntHave('minecraftAccount');
            }

            $pipes = [
                new LikeFilter('username', $request->query->get('username')),
                new LikeFilter('email', $request->query->get('email')),
                new EqualFilter('activated', $request->query->get('activated')),
            ];
            $query = Pipeline::send($query)
                ->through($pipes)
                ->thenReturn()
                ->with('minecraftAccount');

            $this->applyAdminListSort($query, $sortableColumns, $sortState, 'created_at');

            return $query->paginate(50)->withQueryString();
        };

        $transform = function () use ($accounts, $canViewEmail) {
            $paginator = $accounts();
            return [
                'data' => array_map(
                    fn (Account $account): array => AdminAccountData::fromModel($account, $canViewEmail)->toArray(),
                    $paginator->items(),
                ),
                'current_page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'path' => $paginator->path(),
                'next_page_url' => $paginator->nextPageUrl(),
            ];
        };

        if ($request->wantsJson()) {
            return $transform();
        }
        return $this->inertiaRender('Accounts/AccountList', [
            'accounts' => Inertia::defer($transform),
            ...$sortState,
        ]);
    }

    public function show(Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_VIEW);

        $account->load([
            'roles',
            'badges',
            'minecraftAccount',
            'discordAccount',
            'activations',
            'donations',
        ]);

        if ($this->can(WebManagePermission::ACCOUNTS_VIEW_EMAIL)) {
            $account->load('emailChangeRequests');
        }

        return $this->inertiaRender('Accounts/AccountShow', [
            'account' => AdminAccountData::fromModel(
                $account,
                $this->can(WebManagePermission::ACCOUNTS_VIEW_EMAIL),
            ),
        ]);
    }

    public function create()
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        return $this->inertiaRender('Accounts/AccountCreate');
    }

    public function store(Request $request, CreateUnactivatedAccount $createUnactivatedAccount)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $validated = $request->validate([
            'email' => [
                'required',
                'email',
                Rule::unique(Account::tableName(), 'email'),
            ],
            'username' => [
                'required',
                new DiscourseUsernameRule,
                Rule::unique(Account::tableName(), 'username'),
            ],
            'password' => [Password::defaults()],
            'created_at' => ['required', 'date'],
        ]);

        $account = $createUnactivatedAccount->execute(
            email: $validated['email'],
            username: $validated['username'],
            password: $validated['password'],
            sendActivationEmail: false,
        );
        $account->created_at = $validated['created_at'];
        $account->save();

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Account created successfully.']);
    }

    public function edit(Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        return $this->inertiaRender('Accounts/AccountEdit', [
            'account' => AdminAccountData::fromModel($account, true),
        ]);
    }

    public function update(Request $request, Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $validated = $request->validate([
            'email' => [
                'required',
                'email',
                Rule::unique(Account::tableName(), 'email')
                    ->ignore($account),
            ],
            'username' => [
                'required',
                new DiscourseUsernameRule,
                Rule::unique(Account::tableName(), 'username')
                    ->ignore($account),
            ],
            'password' => ['nullable', Password::defaults()],
            'created_at' => ['required', 'date'],
        ]);

        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $createdAt = $validated['created_at'];
        unset($validated['created_at']);

        $account->fill($validated);
        $account->created_at = $createdAt;
        $account->save();

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Account updated successfully.']);
    }
}

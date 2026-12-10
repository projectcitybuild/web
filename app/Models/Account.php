<?php

namespace App\Models;

use Admin9\OidcServer\Concerns\HasOidcClaims;
use Admin9\OidcServer\Contracts\OidcUserInterface;
use Altek\Eventually\Eventually;
use App\Core\Domains\Auditing\AuditAttributes;
use App\Core\Domains\Auditing\Concerns\AppendsSystemAuditTag;
use App\Core\Domains\Auditing\Contracts\LinkableAuditModel;
use App\Core\Utilities\Traits\HasStaticTable;
use App\Http\Routes\RoutesWebAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Laravel\Cashier\Billable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

final class Account extends Authenticatable implements AuditableContract, LinkableAuditModel, OAuthenticatable, OidcUserInterface
{
    use AppendsSystemAuditTag;
    use Auditable;
    use Billable;
    use Eventually;
    use HasApiTokens;
    use HasFactory;
    use HasOidcClaims {
        resolveOidcClaim as protected resolveDefaultOidcClaim;
    }
    use HasStaticTable;
    use Notifiable;

    protected $table = 'accounts';
    protected $auditInclude = [
        'email',
        'username',
        'activated',
    ];
    protected $fillable = [
        'email',
        'username',
        'password',
        'remember_token',
        'last_login_ip',
        'last_login_at',
        'terms_accepted',
    ];
    protected $hidden = [
        'password',
        'remember_token',
        'totp_secret',
        'totp_backup_code',
        'totp_last_used',
        'pm_type',
        'pm_last_four',
        'trial_ends_at',
        'stripe_id',
        'last_login_ip',
    ];
    protected $casts = [
        'last_login_at' => 'datetime',
        'is_totp_enabled' => 'boolean',
        'activated' => 'boolean',
        'terms_accepted' => 'boolean',
    ];

    public function getOidcSubject(): string
    {
        return (string) $this->getAuthIdentifier();
    }

    protected function resolveOidcClaim(string $claim): mixed
    {
        return match ($claim) {
            'sub' => $this->getOidcSubject(),
            'email' => $this->email,
            'name', 'nickname', 'preferred_username' => $this->username,
            'email_verified', 'picture' => null,
            default => $this->resolveDefaultOidcClaim($claim),
        };
    }

    public function minecraftAccount(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayer::class,
            foreignKey: 'account_id',
        );
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Role::class,
            table: 'roles_accounts',
            foreignPivotKey: 'account_id',
            relatedPivotKey: 'role_id',
        );
    }

    public function externalAccounts(): HasMany
    {
        return $this->hasMany(ExternalAccount::class);
    }

    public function discordAccount(): HasOne
    {
        return $this->hasOne(ExternalAccount::class)
            ->where('provider', ExternalAccount::PROVIDER_DISCORD);
    }

    public function getRoleNamesAttribute(): Collection
    {
        return $this->roles()->pluck('name');
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(
            related: Badge::class,
            table: 'badges_pivot',
            foreignPivotKey: 'account_id',
            relatedPivotKey: 'badge_id',
        );
    }

    public function donations(): HasMany
    {
        return $this->hasMany(
            related: Donation::class,
            foreignKey: 'account_id',
        );
    }

    public function donationPerks(): HasMany
    {
        return $this->hasMany(
            related: DonationPerk::class,
            foreignKey: 'account_id',
        );
    }

    public function emailChangeRequests(): HasMany
    {
        return $this->hasMany(
            related: EmailChange::class,
            foreignKey: 'account_id',
        );
    }

    public function activations(): HasMany
    {
        return $this->hasMany(
            related: AccountActivation::class,
            foreignKey: 'account_id',
        );
    }

    public function gamePlayerBans(): HasManyThrough
    {
        return $this->hasManyThrough(
            related: GamePlayerBan::class,
            through: MinecraftPlayer::class,
            firstKey: 'account_id',
            secondKey: 'banned_player_id',
            secondLocalKey: MinecraftPlayer::primaryKey(),
        );
    }

    public function warnings(): HasManyThrough
    {
        return $this->hasManyThrough(
            related: PlayerWarning::class,
            through: MinecraftPlayer::class,
            firstKey: 'account_id',
            secondKey: 'warned_player_id',
            secondLocalKey: MinecraftPlayer::primaryKey(),
        );
    }

    public function builderRankApplications(): HasMany
    {
        return $this->hasMany(
            related: BuilderRankApplication::class,
            foreignKey: 'account_id',
        );
    }

    public function banAppeals(): HasMany
    {
        return $this->hasMany(
            related: BanAppeal::class,
            foreignKey: 'account_id',
        );
    }

    public function isAdmin(): bool
    {
        // Force load to prevent multiple lookups for the same request
        $roles = $this->roles;

        return $roles
            ->where('is_admin', true)
            ->count() > 0;
    }

    public function isStaff(): bool
    {
        // Force load to prevent multiple lookups for the same request
        $roles = $this->roles;

        return $roles
            ->where('role_type', 'staff')
            ->count() > 0;
    }

    public function isArchitect(): bool
    {
        // Force load to prevent multiple lookups for the same request
        $roles = $this->roles;

        return $roles
            ->where('name', 'architect')
            ->count() > 0;
    }

    public function updatePassword(string $newPassword)
    {
        if (empty($newPassword)) {
            throw new \Exception('New password cannot be empty');
        }
        $this->password = Hash::make($newPassword);
        $this->save();
    }

    public function updateLastLogin(string $ip)
    {
        $this->last_login_ip = $ip;
        $this->last_login_at = now();
        $this->save();
    }

    public function resetTotp()
    {
        $this->totp_secret = null;
        $this->totp_backup_code = null;
        $this->totp_last_used = null;
        $this->is_totp_enabled = false;
    }

    public function scopeWhereEmail(Builder $query, string $email)
    {
        $query->where('email', $email);
    }

    public function auditAttributeConfig(): AuditAttributes
    {
        return AuditAttributes::build()
            ->add('email', 'username')
            ->addBoolean('activated')
            ->addArray('role_names');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function transformAudit(array $data): array
    {
        foreach (['old_values', 'new_values'] as $side) {
            if (array_key_exists('roles', $data[$side] ?? [])) {
                $data[$side]['role_names'] = collect($data[$side]['roles'])
                    ->pluck('name')
                    ->all();
                unset($data[$side]['roles']);
            }
        }

        return $this->appendSystemAuditTag($data);
    }

    public function getActivitySubjectLink(): ?string
    {
        return route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $this);
    }

    public function getActivitySubjectName(): ?string
    {
        return $this->username;
    }
}

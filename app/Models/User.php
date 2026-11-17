<?php

namespace App\Models;

use App\Models\Concerns\RecordsUserstamps;
use App\Services\Access\AccessScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, RecordsUserstamps, SoftDeletes;

    /** Security-sensitive columns (is_active, must_change_password, ...) are set explicitly, never mass-assigned. */
    protected $fillable = ['name', 'username', 'email', 'employee_id'];

    protected $hidden = ['password', 'remember_token'];

    private ?AccessScope $resolvedAccessScope = null;

    /** @var array<int, bool> target user id => visible to this actor (see canSeeUser) */
    private array $knownVisibleUserIds = [];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    // ---- Relationships -------------------------------------------------

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot('granted_by', 'created_at');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'user_unit_access')->withPivot('granted_by', 'created_at');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    // ---- Access helpers ------------------------------------------------

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(config('itams.super_admin_role'));
    }

    /** Memoized for the lifetime of this model instance (one HTTP request). */
    public function accessScope(): AccessScope
    {
        return $this->resolvedAccessScope ??= AccessScope::resolve($this);
    }

    public function refreshAccessScope(): void
    {
        $this->resolvedAccessScope = null;
        $this->knownVisibleUserIds = [];
        $this->unsetRelation('roles');
    }

    /** Can this user (as actor) see $target? Memoized per request, like accessScope(). */
    public function canSeeUser(User $target): bool
    {
        if ($this->id === $target->id) {
            return true;
        }

        return $this->knownVisibleUserIds[$target->id]
            ??= self::visibleTo($this)->whereKey($target->getKey())->exists();
    }

    /**
     * Record users that were loaded through visibleTo($this), so policy checks
     * on a list page need no extra query per row.
     *
     * @param  iterable<User>  $users
     */
    public function markUsersVisible(iterable $users): void
    {
        foreach ($users as $user) {
            $this->knownVisibleUserIds[$user->id] = true;
        }
    }

    /** Highest role level held; 0 when the user has no role. */
    public function roleLevel(): int
    {
        return (int) $this->roles->max('level');
    }

    /**
     * Users the actor may see: those sharing at least one unit or managed
     * organization with the actor. Super Admins are visible only to Super Admins.
     */
    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        $scope = $actor->accessScope();

        if ($scope->isUnrestricted()) {
            return $query;
        }

        return $query
            ->where(function (Builder $q) use ($scope, $actor) {
                $q->whereKey($actor->getKey())
                    ->orWhereHas('units', fn (Builder $u) => $u->whereIn('units.id', $scope->unitIds()))
                    ->orWhereHas('organizations', fn (Builder $o) => $o->whereIn('organizations.id', $scope->managedOrganizationIds()));
            })
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', config('itams.super_admin_role')));
    }
}

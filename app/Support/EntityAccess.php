<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

class EntityAccess
{
    public const SUPER_ADMIN_SLUG = 'super-admin';

    public const VIEW = 'view';

    public const CREATE = 'create';

    public const UPDATE = 'update';

    public const DELETE = 'delete';

    /** Sign off requirement-level items (BABOK 5.5). Separate from update on purpose. */
    public const APPROVE = 'approve';

    public static function can(?User $user, string $entity, string $ability): bool
    {
        if ($user === null) {
            return false;
        }

        $user->loadMissing('role.entityPermissions');

        if (self::isSuperAdmin($user)) {
            return true;
        }

        if ($user->is_guest) {
            return ProjectAccess::guestAllows($user, $entity, $ability);
        }

        $permission = $user->role?->entityPermissions
            ->firstWhere('entity', $entity);

        if ($permission === null) {
            return false;
        }

        return match ($ability) {
            self::CREATE => $permission->can_create,
            self::UPDATE => $permission->can_update,
            self::DELETE => $permission->can_delete,
            self::APPROVE => (bool) ($permission->can_approve ?? false),
            default => $permission->can_view,
        };
    }

    public static function authorize(?User $user, string $entity, string $ability): void
    {
        if (! self::can($user, $entity, $ability)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    public static function isSuperAdmin(?User $user): bool
    {
        return $user?->role?->slug === self::SUPER_ADMIN_SLUG;
    }

    /**
     * For pages that combine several entities: viewing any one of them is enough.
     *
     * @param  non-empty-list<string>  $entities
     */
    public static function authorizeViewAny(?User $user, array $entities): void
    {
        foreach ($entities as $entity) {
            if (self::can($user, $entity, self::VIEW)) {
                return;
            }
        }

        self::authorize($user, $entities[0], self::VIEW);
    }

    public static function authorizeSuperAdmin(?User $user): void
    {
        if (! self::isSuperAdmin($user)) {
            throw new AuthorizationException('This action is unauthorized.');
        }
    }

    /**
     * @return list<string>
     */
    public static function entitiesFor(?User $user, ?string $ability = self::VIEW): array
    {
        if ($user === null) {
            return [];
        }

        if (self::isSuperAdmin($user)) {
            return array_keys(CrudEntityRegistry::all());
        }

        if ($user->is_guest) {
            return collect(array_keys(CrudEntityRegistry::all()))
                ->filter(fn (string $entity) => self::can($user, $entity, $ability ?? self::VIEW))
                ->sort()
                ->values()
                ->all();
        }

        $entities = [];

        foreach ($user->role?->entityPermissions ?? [] as $permission) {
            if (self::can($user, $permission->entity, $ability ?? self::VIEW)) {
                $entities[] = $permission->entity;
            }
        }

        sort($entities);

        return $entities;
    }

    /**
     * @return array{entity: string, ability: string}|null
     */
    public static function resolveFromRoute(?Route $route): ?array
    {
        $name = $route?->getName();

        if (! is_string($name) || $name === '') {
            return null;
        }

        if (str_starts_with($name, 'api.')) {
            $parts = explode('.', $name, 3);
            $resource = $parts[1] ?? '';
            $action = $parts[2] ?? '';
            $entity = CrudEntityRegistry::modelFromResource($resource) ?? Str::studly($resource);
        } else {
            $parts = explode('.', $name, 2);
            $resource = $parts[0] ?? '';
            $action = $parts[1] ?? '';
            $entity = Str::studly(Str::singular($resource));
        }

        if (! array_key_exists($entity, CrudEntityRegistry::all())) {
            return null;
        }

        // "preview" renders what was posted and stores nothing.
        $ability = self::abilityForRouteAction($action);

        return [
            'entity' => $entity,
            'ability' => $action === 'preview' ? $ability : self::requireUpdateForWrites($ability, $route->methods()),
        ];
    }

    public static function abilityForRouteAction(string $action): string
    {
        $action = strtolower($action);

        if (str_starts_with($action, 'import')) {
            return self::UPDATE;
        }

        if (str_starts_with($action, 'attachments.')) {
            return $action === 'attachments.show' ? self::VIEW : self::UPDATE;
        }

        return match ($action) {
            'create', 'store', 'modalcreate', 'modalquickcreate' => self::CREATE,
            'edit', 'update', 'modaledit' => self::UPDATE,
            'destroy', 'modaldelete', 'modalshow' => self::DELETE,
            default => self::VIEW,
        };
    }

    public static function abilityForControllerMethod(string $method): string
    {
        $method = strtolower($method);

        if (str_starts_with($method, 'import')) {
            return self::UPDATE;
        }

        return match ($method) {
            'create', 'store', 'modalcreate', 'modalquickcreate' => self::CREATE,
            'edit', 'update', 'modaledit', 'approvetaintform', 'approvetaintstore', 'storeattachment', 'destroyattachment' => self::UPDATE,
            'destroy', 'modaldelete', 'modalshow' => self::DELETE,
            default => self::VIEW,
        };
    }

    /**
     * The name maps above default to VIEW. A request that changes data (anything
     * but GET / HEAD / OPTIONS) needs at least UPDATE, so a new or unlisted write
     * route is refused to view-only roles until it is mapped.
     *
     * @param  list<string>  $httpMethods
     */
    public static function requireUpdateForWrites(string $ability, array $httpMethods): string
    {
        $reads = array_intersect($httpMethods, ['GET', 'HEAD', 'OPTIONS']) !== [];

        return $ability === self::VIEW && ! $reads ? self::UPDATE : $ability;
    }

    public static function abilityForTableAction(string $action): string
    {
        return match ($action) {
            'edit' => self::UPDATE,
            'delete' => self::DELETE,
            default => self::VIEW,
        };
    }
}

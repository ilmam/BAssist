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

        return [
            'entity' => $entity,
            'ability' => self::abilityForRouteAction($action),
        ];
    }

    /**
     * The one table that says which ability an action needs. Keys are action
     * names in lower case without separators, so a route action
     * ("approve-taint.store", "attachments.destroy") and a controller method
     * ("approveTaintStore", "destroyAttachment") are looked up the same way.
     */
    protected const ACTION_ABILITIES = [
        'create' => self::CREATE,
        'store' => self::CREATE,
        'modalcreate' => self::CREATE,
        'modalquickcreate' => self::CREATE,

        'edit' => self::UPDATE,
        'update' => self::UPDATE,
        'modaledit' => self::UPDATE,
        'approvetaint' => self::UPDATE,
        'approvetaintform' => self::UPDATE,
        'approvetaintstore' => self::UPDATE,
        'attachmentsstore' => self::UPDATE,
        'storeattachment' => self::UPDATE,
        'attachmentsdestroy' => self::UPDATE,
        'destroyattachment' => self::UPDATE,

        'destroy' => self::DELETE,
        'modaldelete' => self::DELETE,
        'modalshow' => self::DELETE,

        // A POST that changes nothing (the screen editor's live preview).
        'preview' => self::VIEW,
    ];

    /**
     * Ability for a route action or controller method. An action that is not
     * in the table is judged by the HTTP method: reading (GET, HEAD) needs
     * view, anything else needs update. So a new write action is never open
     * to people who may only view, even when nobody adds it to the table.
     */
    public static function abilityFor(string $action, ?string $httpMethod = null): string
    {
        $key = str_replace(['.', '-', '_'], '', strtolower($action));

        if (str_starts_with($key, 'import')) {
            return self::UPDATE;
        }

        if (isset(self::ACTION_ABILITIES[$key])) {
            return self::ACTION_ABILITIES[$key];
        }

        $httpMethod = strtoupper($httpMethod ?? request()->method());

        return in_array($httpMethod, ['GET', 'HEAD', 'OPTIONS'], true) ? self::VIEW : self::UPDATE;
    }

    public static function abilityForRouteAction(string $action, ?string $httpMethod = null): string
    {
        return self::abilityFor($action, $httpMethod);
    }

    public static function abilityForControllerMethod(string $method, ?string $httpMethod = null): string
    {
        return self::abilityFor($method, $httpMethod);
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

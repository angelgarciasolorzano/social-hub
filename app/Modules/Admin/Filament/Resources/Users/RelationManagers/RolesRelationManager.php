<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Resources\Users\RelationManagers;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Resources\Users\Pages\ViewUser;
use App\Modules\Admin\Models\Role;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;
use Spatie\Permission\Models\Permission;

/**
 * The Admin roles of a user with the permissions each grants, read-only: roles are changed with the
 * page's "Manage roles" action.
 */
class RolesRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'roles';

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return TranslatedText::of('admin/roles.users.relation.title');
    }

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if (! $ownerRecord instanceof User || $pageClass !== ViewUser::class) {
            return false;
        }

        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && Gate::forUser($authenticatedUser)->allows('view', $ownerRecord)
            && Gate::forUser($authenticatedUser)->allows('viewAny', Role::class);
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->loadingSkeleton()
            ->modifyQueryUsing(function (Builder $query): Builder {
                $query->getQuery()->where('roles.guard_name', 'admin');

                return $query->with('permissions');
            })
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(TranslatedText::of('admin/roles.users.relation.role'))
                    ->formatStateUsing(fn (Role $record): string => $record->displayName())
                    ->description(fn (Role $record): string => $record->name),
                TextColumn::make('description')
                    ->label(TranslatedText::of('admin/roles.users.relation.description'))
                    ->state(fn (Role $record): ?string => $record->displayDescription())
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('permissions_list')
                    ->label(TranslatedText::of('admin/roles.users.relation.permissions'))
                    ->state(fn (Role $record): array => $record->permissions
                        ->map(static fn (Permission $permission): string => AdminPermission::tryFrom($permission->name)?->label() ?? $permission->name)
                        ->values()
                        ->all())
                    ->badge()
                    ->wrap(),
            ])
            ->paginated(false)
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}

<?php

namespace Webkul\Support\Filament\Forms\Components;

use Filament\Forms\Components\Repeater as BaseRepeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Webkul\Security\Enums\PermissionType;
use Webkul\Security\Models\User;

/**
 * Settings field for the approval levels read by HasApprovalSteps. The order of the rows is the order of approval.
 */
class ApprovalLevels extends BaseRepeater
{
    protected ?string $firstAmountField = null;

    /**
     * Starts the first level with the amount of a sibling field.
     */
    public function firstAmountFrom(string $field): static
    {
        $this->firstAmountField = $field;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('support::approval.levels.label'))
            ->helperText(__('support::approval.levels.helper-text'))
            ->addActionLabel(__('support::approval.levels.add'))
            ->defaultItems(0)
            ->columns(3)
            ->live()
            ->schema([
                TextInput::make('name')
                    ->label(__('support::approval.levels.fields.name'))
                    ->required()
                    ->maxLength(255),
                Select::make('approver_ids')
                    ->label(__('support::approval.levels.fields.approvers'))
                    ->helperText(__('support::approval.levels.fields.approvers-helper-text'))
                    ->options(fn (): array => User::query()
                        ->where('is_active', true)
                        ->whereIn('resource_permission', [PermissionType::GLOBAL, PermissionType::GROUP])
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->multiple()
                    ->searchable()
                    ->required(),
                TextInput::make('min_amount')
                    ->label(__('support::approval.levels.fields.min-amount'))
                    ->helperText(__('support::approval.levels.fields.min-amount-helper-text'))
                    ->numeric()
                    ->minValue(0)
                    ->default(fn (Get $get): mixed => $this->firstAmountField && count($get('../')) === 1 ? $get("../../{$this->firstAmountField}") : 0)
                    ->required(),
            ]);
    }
}

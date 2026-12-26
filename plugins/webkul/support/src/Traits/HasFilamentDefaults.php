<?php

namespace Webkul\Support\Traits;

use Filament\Facades\Filament;
use Filament\Infolists\Components\TextEntry as BaseTextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\Summarizers\Sum as BaseSum;
use Filament\Tables\Columns\TextColumn as BaseTextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Webkul\Support\Filament\Infolists\Components\TextEntry;
use Webkul\Support\Filament\Tables\Columns\Summarizers\Sum;
use Webkul\Support\Filament\Tables\Columns\TextColumn;

trait HasFilamentDefaults
{
    protected function registerFilamentDefaults(): void
    {
        Fieldset::configureUsing(fn (Fieldset $fieldset) => $fieldset->columnSpanFull());

        Grid::configureUsing(fn (Grid $grid) => $grid->columnSpanFull());

        Section::configureUsing(fn (Section $section) => $section->columnSpanFull());

        Group::configureUsing(fn (Group $group) => $group->collapsible());

        Table::configureUsing(fn (Table $table) => $table
            ->defaultCurrency(fn (): string => default_currency_code())
            ->defaultNumberLocale(fn (): string => number_locale()));

        Schema::configureUsing(fn (Schema $schema) => $schema
            ->defaultCurrency(fn (): string => default_currency_code())
            ->defaultNumberLocale(fn (): string => number_locale()));

        $this->app->bind(BaseTextColumn::class, TextColumn::class);

        $this->app->bind(BaseTextEntry::class, TextEntry::class);

        $this->app->bind(BaseSum::class, Sum::class);
    }

    protected function registerHooks(): void
    {
        $version = '1.8.0';

        FilamentView::registerRenderHook(
            PanelsRenderHook::USER_MENU_PROFILE_BEFORE,
            fn (): string => Filament::getCurrentPanel()?->getId() === 'pos' ? '' : Blade::render(<<<'BLADE'
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item>
                        <div class="flex items-center gap-2">
                            <img
                                src="{{ url('cache/logo.png') }}"
                                width="24"
                                height="24"
                            />

                            {{ __('support::support.version', ['version' => $version]) }}
                        </div>
                    </x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            BLADE, [
                'version' => $version,
            ]),
        );
    }
}

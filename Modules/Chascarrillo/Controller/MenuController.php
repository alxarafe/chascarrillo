<?php

declare(strict_types=1);

/*
 * Copyright (C) 2024-2026 Rafael San José <rsanjose@alxarafe.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Modules\Chascarrillo\Controller;

use Alxarafe\Infrastructure\Http\Controller\ResourceController;
use Modules\Chascarrillo\Model\Menu;
use Alxarafe\Infrastructure\Attribute\Menu as MenuAttr;

#[MenuAttr(
    menu: 'main_menu',
    label: 'Menús del Sitio',
    icon: 'fas fa-bars',
    order: 47,
    permission: 'Chascarrillo.Menu.doIndex'
)]
class MenuController extends ResourceController
{
    public static function getModuleName(): string
    {
        return 'Chascarrillo';
    }

    
    public static function getControllerName(): string
    {
        return 'Menu';
    }

    
    protected function getModelClassName(): string
    {
        return Menu::class;
    }

    
    protected function getListColumns(): array
    {
        return [
            'id',
            'name',
            'slug',
        ];
    }

    
    protected function getEditFields(): array
    {
        return [
            'id' => new \Alxarafe\ResourceController\Component\Fields\Text('id', 'ID', ['readonly' => true]),
            'name' => new \Alxarafe\ResourceController\Component\Fields\Text('name', 'Nombre'),
            'slug' => new \Alxarafe\ResourceController\Component\Fields\Text('slug', 'Slug'),
        ];
    }

    /**
     * @return void
     */
    
    protected function beforeEdit(): void
    {
        $this->setDefaultTemplate('menu/edit');

        if ($this->recordId && $this->recordId !== 'new') {
            $menu = Menu::find($this->recordId);
            if ($menu instanceof Menu) {
                $data = $menu->toArray();
                $data['items'] = $menu->allItems()->get()->toArray();
                $this->addVariable('data', $data);
            }
        }
    }

    /**
     * @return void
     */
    
    protected function saveRecord(): void
    {
        $id = $_POST['id'] ?? null;
        $rawData = $_POST['data'] ?? [];
        $data = [];
        $items = [];
        if (is_array($rawData)) {
            $rawItems = $rawData['items'] ?? [];
            if (is_array($rawItems)) {
                $items = $rawItems;
            }
            unset($rawData['items']);
            foreach ($rawData as $key => $value) {
                if (is_string($key)) {
                    $data[$key] = $value;
                }
            }
        }

        if ($id === 'new') {
            $menu = new Menu();
        } else {
            $menu = Menu::find($id);
        }

        if (!$menu) {
            $this->jsonResponse(['status' => 'error', 'message' => 'Menú no encontrado']);
            return;
        }

        // Hierarchical editorial menus are managed by navigation.md, not the flat editor.
        if (
            ($menu->exists && $menu->allItems()->whereNotNull('parent_id')->exists())
            || (($menu->slug === 'header-menu' || ($data['slug'] ?? null) === 'header-menu')
                && is_file(constant('APP_PATH') . '/Content/import/navigation.md'))
        ) {
            $this->jsonResponse(['status' => 'error', 'message' => 'Este menú se gestiona mediante Content/import/navigation.md.']);
            return;
        }

        $menu->fill($data);
        if ($menu instanceof Menu && $menu->save()) {
            // Sync items
            $existingIds = [];
            foreach ($items as $itemData) {
                $itemId = $itemData['id'] ?? null;
                if ($itemId) {
                    $item = $menu->allItems()->whereKey($itemId)->first();
                } else {
                    $item = new \Modules\Chascarrillo\Model\MenuItem();
                    $item->menu_id = (int)$menu->id;
                }

                if ($item instanceof \Modules\Chascarrillo\Model\MenuItem) {
                    $item->fill($itemData);
                    $item->is_active = true;
                    $item->save();
                    $existingIds[] = $item->id;
                }
            }

            // Remove items not in the list
            \Modules\Chascarrillo\Model\MenuItem::where('menu_id', $menu->id)
                ->whereNotIn('id', $existingIds)
                ->delete();

            $this->jsonResponse(['status' => 'success', 'message' => 'Menú guardado correctamente']);
        } else {
            $this->jsonResponse(['status' => 'error', 'message' => 'Error al guardar el menú']);
        }
    }
}

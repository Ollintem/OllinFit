<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission; // Necesario para gestionar los permisos

class RoleController extends Controller
{
    // 1. Muestra el formulario de creación
    public function create()
    {
        return view('roles.create');
    }

    // 2. Guardar el rol y sus permisos
    public function store(Request $request)
    {
        // 1. Validación de los datos recibidos
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name', // El nombre no debe repetirse
            'permissions' => 'nullable|array', // Permisos seleccionados (puede venir vacío)
        ]);

        // 2. Creación del rol en la base de datos
        $role = Role::create([
            'name' => $request->name,
            'description' => $request->description, // Descripción del rol
        ]);

        // 3. Asignación de los permisos seleccionados mediante Spatie
        if ($request->has('permissions')) {
            // syncPermissions elimina los permisos anteriores y asigna los nuevos
            $role->syncPermissions($request->permissions);
        }

        // 4. Redirección a la pantalla principal con mensaje de confirmación
        return redirect()->route('empleados.index')->with('success', 'Rol creado y permisos asignados correctamente.');
    }
    // Mostrar el formulario de edición
    public function edit(Role $role)
    {
        // Bloqueo de seguridad: impide editar el rol Administrador mediante la URL
        if ($role->name === 'Administrador') {
            return redirect()->route('empleados.index')->with('error', 'El rol de Administrador no se puede editar.');
        }

        // Se obtienen todos los permisos existentes en la base de datos
        $permissions = Permission::all();
        
        return view('roles.edit', compact('role', 'permissions'));
    }

    // Actualizar el rol y sus permisos
    public function update(Request $request, Role $role)
    {
        // Bloqueo de seguridad: el rol Administrador no se puede modificar por URL
        if ($role->name === 'Administrador') {
            return redirect()->route('empleados.index')->with('error', 'El rol de Administrador no se puede editar.');
        }

        // 1. Validación de datos (el nombre no debe repetirse en otro rol)
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name,' . $role->id,
            'permissions' => 'nullable|array' // array de IDs de permisos
        ]);

        // 2. Actualizar el nombre del rol
        $role->update(['name' => $request->name]);

        // 3. Sincronizar los permisos (Spatie automáticamente quita los desmarcados y agrega los nuevos)
        $role->syncPermissions($request->permissions ?? []);

        // 4. Redirigir de regreso a la pantalla de empleados/roles
        return redirect()->route('empleados.index')->with('success', 'Rol y permisos actualizados correctamente.');
    }
    // Eliminar el rol
    public function destroy(Role $role)
    {
        // Bloqueo de seguridad: impide eliminar el rol de Administrador
        if ($role->name === 'Administrador') {
            return redirect()->route('empleados.index')->with('error', 'Por seguridad, el rol de Administrador no se puede eliminar.');
        }

        // Se elimina el rol
        $role->delete();

        // Redirección con mensaje de confirmación
        return redirect()->route('empleados.index')->with('success', 'Rol eliminado correctamente.');
    }
}
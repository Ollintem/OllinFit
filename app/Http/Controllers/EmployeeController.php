<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage; // Necesario para eliminar fotografías anteriores
use Spatie\Permission\Models\Role;

class EmployeeController extends Controller
{
    // 1. Mostrar la lista de empleados
    public function index()
    {
        $employees = User::all(); 
        $roles = Role::all();
        return view('employees.index', compact('employees', 'roles'));
    }

    // 2. Mostrar el formulario para crear un empleado
    public function create()
    {
        $roles = Role::all();
        return view('employees.create', compact('roles'));
    }

    // 3. Guardar el nuevo empleado
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => 'required|exists:roles,name', 
            'phone' => 'nullable|string|max:15',
            'hire_date' => 'nullable|date',
            'profile_photo_path' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
        ]);

        // SEGURIDAD: solo un Administrador puede crear a otro Administrador.
        if ($request->role === 'Administrador' && ! $request->user()->hasRole('Administrador')) {
            abort(403, 'No tienes permiso para asignar el rol de Administrador.');
        }

        $photoPath = null;
        if ($request->hasFile('profile_photo_path')) {
            $photoPath = $request->file('profile_photo_path')->store('profile-photos', 'public');
        }

        $user = User::create([
            'name' => $request->name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => Hash::make($request->password), 
            'phone' => $request->phone,
            'hire_date' => $request->hire_date,
            'is_active' => $request->boolean('is_active'), 
            'profile_photo_path' => $photoPath,
        ]);

        $user->assignRole($request->role);

        return redirect()->route('empleados.index')->with('success', 'Empleado registrado correctamente.');
    }

    // 4. Mostrar el formulario de edición
    public function edit(User $empleado)
    {
        $roles = Role::all();
        // Se envían los datos del empleado y los roles disponibles a la vista de edición
        return view('employees.edit', compact('empleado', 'roles'));
    }

    // 5. Actualizar los datos en la base de datos
    public function update(Request $request, User $empleado)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            // La regla unique:users,email,{id} permite conservar el mismo correo sin marcar error
            'email' => 'required|string|email|max:255|unique:users,email,' . $empleado->id,
            'password' => 'nullable|string|min:8', // Opcional
            'role' => 'required|exists:roles,name',
            'phone' => 'nullable|string|max:15',
            'hire_date' => 'nullable|date',
            'profile_photo_path' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
        ]);

        // SEGURIDAD: las cuentas de Administrador solo las puede editar otro Administrador
        // (evita que un rol inferior le cambie la contraseña o el rol a un admin).
        if ($empleado->hasRole('Administrador') && ! $request->user()->hasRole('Administrador')) {
            abort(403, 'No tienes permiso para editar a un Administrador.');
        }

        // SEGURIDAD: solo un Administrador puede otorgar el rol de Administrador.
        if ($request->role === 'Administrador' && ! $request->user()->hasRole('Administrador')) {
            abort(403, 'No tienes permiso para asignar el rol de Administrador.');
        }

        // Se preparan los datos básicos (excluyendo campos especiales)
        $data = [
            'name' => $request->name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'hire_date' => $request->hire_date,
            'is_active' => $request->boolean('is_active'),
        ];

        // La contraseña se actualiza únicamente si se proporcionó una nueva
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        // Si se proporcionó una nueva fotografía
        if ($request->hasFile('profile_photo_path')) {
            // Se elimina la fotografía anterior del servidor, si existía
            if ($empleado->profile_photo_path) {
                Storage::disk('public')->delete($empleado->profile_photo_path);
            }
            // Se almacena la nueva fotografía
            $data['profile_photo_path'] = $request->file('profile_photo_path')->store('profile-photos', 'public');
        }

        // Se actualiza el empleado
        $empleado->update($data);

        // Se actualiza su rol mediante Spatie (syncRoles reemplaza el rol anterior por el nuevo)
        $empleado->syncRoles([$request->role]);

        // Panel de permisos por empleado (override del rol). Solo el Administrador puede
        // configurarlo, para no abrir una vía de escalamiento de privilegios.
        if ($request->user()->hasRole('Administrador')) {
            // Universo editable: todos los permisos de la matriz excepto los "solo_admin".
            $todos = collect(config('permisos'))
                ->reject(fn ($modulo) => ! empty($modulo['solo_admin']))
                ->flatMap(fn ($modulo) => array_keys($modulo['permisos']))
                ->all();

            // Lo que el Administrador dejó marcado (acotado al universo editable).
            $marcados = array_values(array_intersect((array) $request->input('permissions', []), $todos));

            // Permisos que otorga el ROL recién asignado (acotados al universo editable).
            $empleado->load('roles.permissions');
            $delRol = array_values(array_intersect($empleado->getPermissionsViaRoles()->pluck('name')->all(), $todos));

            // Directos = marcados que NO vienen del rol. Denegados = del rol que quedaron sin marcar.
            $directos  = array_values(array_diff($marcados, $delRol));
            $denegados = array_values(array_diff($delRol, $marcados));

            $empleado->syncPermissions($directos);

            $idsDenegados = \Spatie\Permission\Models\Permission::whereIn('name', $denegados)->pluck('id')->all();
            $empleado->deniedPermissions()->sync($idsDenegados);
        }

        return redirect()->route('empleados.index')->with('success', 'Datos del empleado actualizados.');
    }

    // 6. Eliminar al empleado
    public function destroy(User $empleado)
    {
        // SEGURIDAD: no puedes eliminar tu propia cuenta (evita quedarte fuera del sistema).
        if ($empleado->id === auth()->id()) {
            return redirect()->route('empleados.index')->with('error', 'No puedes eliminar tu propia cuenta.');
        }

        // SEGURIDAD: solo un Administrador puede eliminar a otro Administrador.
        if ($empleado->hasRole('Administrador') && ! auth()->user()->hasRole('Administrador')) {
            abort(403, 'No tienes permiso para eliminar a un Administrador.');
        }

        // SEGURIDAD: no se puede eliminar al último Administrador del sistema.
        if ($empleado->hasRole('Administrador') && User::role('Administrador')->count() <= 1) {
            return redirect()->route('empleados.index')->with('error', 'No puedes eliminar al último Administrador del sistema.');
        }

        // Se elimina su fotografía del servidor para liberar espacio
        if ($empleado->profile_photo_path) {
            Storage::disk('public')->delete($empleado->profile_photo_path);
        }

        // Se elimina el registro de la base de datos
        $empleado->delete();

        return redirect()->route('empleados.index')->with('success', 'Empleado eliminado del sistema.');
    }
}
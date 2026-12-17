<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    // =========================================================
    // 1. Mostrar la lista de productos
    // =========================================================
   public function index()
{
    $productos = \App\Models\Product::all(); // Puede aplicarse paginación según se requiera
    
    return view('productos.index', compact('productos'));
}

    // =========================================================
    // 2. Mostrar el formulario para crear un producto
    // =========================================================
    public function create()
    {
        return view('productos.create');
    }

    // =========================================================
    // 3. Guardar el producto y convertir imagen a WEBP
    // =========================================================
public function store(Request $request)
{
    // Determina si el artículo es un servicio (acceso) a partir de los datos del formulario:
    // si 'tipo_item' es 'acceso' se interpreta como servicio; de lo contrario, como producto físico.
    $esAcceso = ($request->input('is_service') == 1 || $request->input('type') === 'Acceso');

    $product = new Product();
    $product->name = $request->name;
    $product->price = $request->price;
   $product->is_service = $request->input('is_service', 0);
    if ($product->is_service) {
        $product->stock = 0;
        $product->min_stock = 0;
        $product->image_path = null;
    } else {
        $product->stock = $request->stock ?? 0;
        $product->min_stock = $request->min_stock ?? 5;

        if ($request->hasFile('image')) {
            $product->image_path = $this->convertirYGuardarWebp($request->file('image'), 'products');
        }
    }

    $product->save();

    return redirect()->route('productos.index')->with('success', '¡Artículo registrado correctamente!');
}
    // =========================================================
    // 4. Mostrar el formulario para editar/reabastecer
    // =========================================================
    public function edit(Product $product)
    {
        return view('productos.edit', compact('product'));
    }

    // =========================================================
    // 5. Actualizar los datos y reemplazar imagen en WEBP
    // =========================================================
 public function update(Request $request, Product $product)
{
    $request->validate([
        'name' => 'required|string|max:255',
        'price' => 'required|numeric',
        'tipo_item' => 'required|string|in:extra,acceso',
        'min_stock' => 'nullable|integer|min:0',
        'image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
    ]);

    $product->name = $request->name;
    $product->price = $request->price;
    $product->min_stock = $request->min_stock ?? 5;
    
    // El tipo se determina a partir del menú desplegable, no de una casilla de verificación
    $product->is_service = ($request->tipo_item === 'acceso'); 

    if ($product->is_service) {
        $product->stock = 0; // Los pases no llevan inventario físico
        $product->image_path = null; // Los pases no llevan imagen
    } else {
        $product->stock += $request->input('stock_a_agregar', 0);

        if ($request->hasFile('image')) {
            if ($product->image_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($product->image_path)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($product->image_path);
            }
            // Conversión y almacenamiento automático de la imagen en formato WebP
            $product->image_path = $this->convertirYGuardarWebp($request->file('image'), 'products');
        }
    }

    $product->save();

    return redirect()->route('productos.index')->with('success', '¡Información actualizada correctamente!');
}

    // =========================================================
    // 6. Eliminar un producto
    // =========================================================
    public function destroy(Product $product)
    {
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
        
        $product->delete();

        return redirect()->route('productos.index')->with('success', 'Producto eliminado.');
    }


    // =========================================================
    // FUNCIÓN PRIVADA: conversor automático a WebP
    // =========================================================
    private function convertirYGuardarWebp($archivo, $carpeta)
    {
        // 1. Se genera un nombre único con extensión .webp
        $nombreArchivo = uniqid() . '.webp';

        // 2. Se verifica que exista la carpeta destino en public/storage
        $rutaDestino = storage_path('app/public/' . $carpeta);
        if (!file_exists($rutaDestino)) {
            mkdir($rutaDestino, 0755, true);
        }

        // 3. Se carga la imagen original en memoria
        $imagen = imagecreatefromstring(file_get_contents($archivo->getRealPath()));

        // 4. Se preservan las transparencias para archivos PNG sin fondo
        imagealphablending($imagen, false);
        imagesavealpha($imagen, true);

        // 5. Se guarda la imagen en formato WebP con calidad del 80% (buena relación peso/calidad)
        $rutaCompleta = $rutaDestino . '/' . $nombreArchivo;
        imagewebp($imagen, $rutaCompleta, 80);

        // 6. Se libera la memoria
        imagedestroy($imagen);

        // 7. Se retorna la ruta relativa para almacenarla en la base de datos
        return $carpeta . '/' . $nombreArchivo;
    }
}
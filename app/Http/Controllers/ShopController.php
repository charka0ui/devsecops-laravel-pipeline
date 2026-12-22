<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ⚠️ Contrôleur en cours de correction (phase 2).
 * Les failles restantes sont numérotées VULN-xx et documentées dans le README.
 */
class ShopController extends Controller
{
    public function index()
    {
        return view('shop.index', [
            'products' => Product::orderBy('name')->get(),
        ]);
    }

    public function search(Request $request)
    {
        $q = $request->query('q', '');

        // Correction VULN-01 (injection SQL, CWE-89).
        // La saisie n'est plus concaténée dans le SQL : elle est transmise comme
        // paramètre lié. Le moteur reçoit la requête et les données séparément,
        // donc une valeur comme "' UNION SELECT ..." est traitée comme du texte
        // à chercher, jamais comme de la syntaxe SQL.
        // Les métacaractères LIKE (% et _) sont échappés pour que l'utilisateur
        // ne puisse pas élargir la recherche à toute la table.
        $pattern = '%' . addcslashes($q, '%_\\') . '%';

        $results = DB::select(
            'SELECT id, name, price FROM products WHERE name LIKE ? ESCAPE ?',
            [$pattern, '\\']
        );

        return view('shop.search', [
            'q' => $q,
            'results' => $results,
        ]);
    }

    public function download(Request $request)
    {
        $file = $request->query('file', 'catalogue.txt');

        // VULN-06 : path traversal — aucun contrôle sur le nom du fichier.
        // Exemple : /download?file=../../.env
        return response()->download(storage_path('app/public/' . $file));
    }
}

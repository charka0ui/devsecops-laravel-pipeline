<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Contrôleur de la boutique TechShop.
 *
 * Version corrigée (phase 2). La version volontairement vulnérable, avec ses
 * failles numérotées VULN-01 à VULN-08, reste consultable sur la branche
 * `vulnerable` et sert de point de comparaison dans le README.
 */
class ShopController extends Controller
{
    /**
     * Fichiers que la route /download est autorisée à servir.
     *
     * Liste blanche volontairement explicite : tout ce qui n'y figure pas est
     * refusé. Une liste noire ("interdire ..", "interdire /etc") serait
     * contournable par encodage ou par un chemin inattendu.
     */
    private const DOWNLOADABLE_FILES = [
        'catalogue.txt',
    ];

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
        $requested = (string) $request->query('file', 'catalogue.txt');

        // Correction VULN-06 (path traversal, CWE-22). Trois barrières :
        //   1. basename() retire toute composante de chemin ("../../.env" -> ".env") ;
        //   2. la liste blanche n'accepte que des noms connus à l'avance ;
        //   3. Storage::disk('public') confine la lecture à storage/app/public,
        //      au lieu de construire un chemin absolu par concaténation.
        $file = basename($requested);

        abort_unless(in_array($file, self::DOWNLOADABLE_FILES, true), 404);
        abort_unless(Storage::disk('public')->exists($file), 404);

        return Storage::disk('public')->download($file);
    }
}

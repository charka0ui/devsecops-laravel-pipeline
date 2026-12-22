@extends('layout')

@section('content')
    {{-- Correction VULN-02 (XSS réfléchi, CWE-79).
         {{ }} applique l'échappement HTML automatique de Blade : une saisie
         comme <script>alert(1)</script> s'affiche comme du texte au lieu d'être
         exécutée par le navigateur. {!! !!} ne doit servir qu'à du HTML de
         confiance, jamais à une valeur venant de l'utilisateur. --}}
    <h2>Résultats pour : {{ $q }}</h2>
    <table>
        <tr><th>#</th><th>Produit</th><th>Prix</th></tr>
        @forelse ($results as $row)
            <tr>
                <td>{{ $row->id }}</td>
                <td>{{ $row->name }}</td>
                <td>{{ $row->price }}</td>
            </tr>
        @empty
            <tr><td colspan="3">Aucun résultat.</td></tr>
        @endforelse
    </table>
@endsection

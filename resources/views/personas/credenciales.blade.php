<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Imprimir credenciales</title>
    <style>
        body { color: #151515; font-family: system-ui, sans-serif; margin: 1rem; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
        header h1 { font-size: 1.4rem; margin: 0; }
        main { display: grid; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); gap: .6rem; }
        article { display: grid; align-content: start; justify-items: center; text-align: center; gap: .25rem; padding: .55rem; border: 1px dashed #777; break-inside: avoid; }
        article img { display: block; width: 33mm; height: 33mm; }
        article p { font-size: .85rem; margin: 0; }
        @media screen {
            body { max-width: 1120px; margin: auto; padding: 1rem; color: #13271a; background: #f4f9f4; }
            header { flex-wrap: wrap; }
            header h1 { letter-spacing: -.03em; }
            button { border: 0; padding: .8rem 1.25rem; border-radius: 9px; background: #0f6e1c; color: white; font: inherit; font-weight: 600; cursor: pointer; }
            button:hover { background: #0a3f11; }
            article { padding: 1rem; border: 1px solid #d5e2d6; border-radius: 12px; background: white; overflow-wrap: anywhere; }
        }
        @page { size: A4; margin: 10mm; }
        @media print {
            body { margin: 0; }
            header { display: none; }
            main { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 2mm; }
        }
    </style>
</head>
<body>
    <header><h1>Imprimir credenciales</h1><button type="button" onclick="window.print()">Imprimir</button></header>
    <main>
        @foreach($personas as $persona)
            <article>
                <img src="{{ route('trabajadores.qr', $persona) }}" width="150" height="150" alt="QR de {{ $persona->nombre_completo }}">
                <strong>{{ $persona->nombre_completo }}</strong>
                <p>{{ $persona->empresa->nombre }}</p>
                <p>{{ $persona->rut }}</p>
            </article>
        @endforeach
    </main>
</body>
</html>

<?php

namespace App\Support;

/**
 * Guía de compra por producto: qué opción conviene más para la salud y marcas comunes de cada una.
 *
 * Niveles: recomendado · moderado (con moderación) · ocasional (solo de vez en cuando).
 * Criterio general (no sustituye la etiqueta ni la indicación de un nutriólogo): preferir alimentos frescos y
 * mínimamente procesados, integrales, sin azúcar añadida y bajos en sodio; revisar los sellos de advertencia
 * del etiquetado mexicano (NOM-051): exceso de azúcares, grasas saturadas, grasas trans, sodio o calorías.
 * Las marcas son ejemplos comunes en México, no una recomendación de una marca sobre otra.
 * Marcas propias de tienda: Great Value (Walmart), Aurrera (Bodega Aurrera), Member's Mark (Sam's Club), Kirkland Signature (Costco).
 */
class ProductGuide
{
    public const LEVELS = ['recomendado', 'moderado', 'ocasional'];

    /** Consejo general para cualquier producto empaquetado. */
    public const LABEL_TIP = 'Entre marcas de la misma opción, elige la que tenga menos sellos de advertencia. Las marcas propias de la tienda suelen costar menos.';

    private const FRESH = ['level' => 'recomendado', 'tip' => 'Fruta y verdura fresca: entre más variedad y colores, mejor. La de temporada suele estar más barata, y en mercado o tianguis normalmente cuesta menos que en el súper.', 'options' => [
        ['Mercado o tianguis', 'recomendado', ['Mercado', 'Tianguis', 'Central de Abasto'], 'Suele ser lo más barato y fresco.'],
        ['Supermercado', 'recomendado', ['Walmart', 'Soriana', 'Chedraui', 'La Comer', 'HEB'], 'Revisa las ofertas de martes y miércoles de frutas y verduras.'],
    ]];

    public const GUIDE = [
        // ---- Tortillería y panadería ----
        'Tortillas' => ['level' => 'recomendado', 'tip' => 'La tortilla de maíz nixtamalizado aporta fibra y calcio.', 'options' => [
            ['Maíz de tortillería', 'recomendado', ['Tortillería de tu colonia'], 'Recién hecha y sin conservadores.'],
            ['Maíz empacada', 'recomendado', ['Milpa Real', 'Mission', 'Great Value'], 'Revisa que sea solo de maíz.'],
            ['Harina de trigo', 'ocasional', ['Tía Rosa', 'Mission', 'Milpa Real', 'Great Value'], 'Más grasa y sodio que la de maíz.'],
        ]],
        'Pan de caja' => ['level' => 'moderado', 'tip' => 'Busca que el primer ingrediente sea harina integral, no solo que diga "integral".', 'options' => [
            ['Integral 100%', 'recomendado', ['Bimbo Integral', 'Bimbo Cero Cero', 'Oroweat 100% Integral'], 'Más fibra: te llena más.'],
            ['Multigrano', 'moderado', ['Bimbo Multigrano', 'Oroweat 12 Granos'], 'Revisa que no sea harina refinada con semillas encima.'],
            ['Blanco', 'ocasional', ['Bimbo Blanco', 'Wonder', 'Great Value'], 'Harina refinada, poca fibra.'],
        ]],
        'Tostadas' => ['level' => 'moderado', 'tip' => 'Las horneadas tienen mucha menos grasa que las fritas.', 'options' => [
            ['Horneadas', 'recomendado', ['Sanissimo', 'Milpa Real horneadas'], null],
            ['Fritas', 'ocasional', ['Charras', 'Milpa Real', 'Great Value'], 'Más grasa.'],
        ]],

        // ---- Despensa ----
        'Huevo' => ['level' => 'recomendado', 'tip' => 'Proteína completa y económica. El huevo rojo y el blanco nutren igual: compra el más barato.', 'options' => [
            ['Blanco o rojo', 'recomendado', ['Bachoco', 'San Juan', 'El Calvario', 'Great Value', 'Member\'s Mark', 'Kirkland Signature'], null],
        ]],
        'Arroz' => ['level' => 'moderado', 'tip' => 'Acompáñalo con frijol o lenteja: juntos forman una proteína completa.', 'options' => [
            ['Integral', 'recomendado', ['Verde Valle Integral', 'Schettino Integral', 'Great Value Integral'], 'Más fibra; tarda un poco más en cocerse.'],
            ['Blanco', 'moderado', ['Verde Valle', 'Schettino', 'SOS', 'Morelos', 'Great Value', 'a granel'], null],
            ['Precocido o instantáneo', 'ocasional', ['Ben\'s Original (Uncle Ben\'s)', 'Verde Valle listo'], 'Más caro por kilo y suele traer sodio.'],
        ]],
        'Frijol' => ['level' => 'recomendado', 'tip' => 'Fibra, proteína y hierro, y de lo más barato de la canasta.', 'options' => [
            ['En grano (negro, pinto, bayo, peruano)', 'recomendado', ['Verde Valle', 'Schettino', 'Great Value', 'a granel'], 'Cuécelo en olla exprés y congela porciones.'],
            ['Refritos de lata o bolsa', 'moderado', ['La Sierra', 'Isadora', 'La Costeña', 'Ducal', 'Great Value'], 'Más sodio y grasa.'],
        ]],
        'Lentejas' => ['level' => 'recomendado', 'tip' => 'Fibra, proteína y hierro; se cuecen rápido y no necesitan remojo.', 'options' => [
            ['En grano', 'recomendado', ['Verde Valle', 'Schettino', 'Great Value', 'a granel'], null],
        ]],
        'Aceite' => ['level' => 'moderado', 'tip' => 'Usa poco: una cucharada por persona alcanza para cocinar. No lo reutilices muchas veces.', 'options' => [
            ['Oliva', 'recomendado', ['Carbonell', 'Borges', 'Ybarra', 'Kirkland Signature', 'Great Value'], 'Grasa más saludable; más cara. Ideal en crudo o a fuego medio.'],
            ['Canola', 'recomendado', ['Capullo', 'Great Value'], 'Buena opción para cocinar a diario.'],
            ['Maíz, soya o mezcla vegetal', 'moderado', ['Nutrioli', 'Mazola', '1-2-3', 'Patrona', 'Great Value'], null],
            ['Manteca', 'ocasional', ['Inca', 'manteca de cerdo'], 'Alta en grasa saturada.'],
        ]],
        'Azúcar' => ['level' => 'ocasional', 'tip' => 'Ninguna azúcar es "saludable": la mascabado o morena también es azúcar. Reduce poco a poco.', 'options' => [
            ['Estándar o refinada', 'ocasional', ['Zulka', 'Great Value', 'Member\'s Mark', 'a granel'], null],
            ['Mascabado o morena', 'ocasional', ['Zulka Morena', 'Great Value'], 'Mismo efecto que la blanca.'],
        ]],
        'Sal' => ['level' => 'moderado', 'tip' => 'Usa poca; mejor sazona con limón, ajo y especias.', 'options' => [
            ['Yodada con flúor', 'recomendado', ['La Fina', 'Sal Sol', 'Great Value'], 'El yodo es importante para la tiroides.'],
        ]],
        'Pasta para sopa' => ['level' => 'moderado', 'tip' => 'Agrégale verdura a la sopa para que rinda y nutra más.', 'options' => [
            ['Integral', 'recomendado', ['Barilla Integral', 'La Moderna Integral'], 'Más fibra.'],
            ['Regular', 'moderado', ['La Moderna', 'Barilla', 'Yemina', 'Great Value'], null],
            ['Sopa instantánea', 'ocasional', ['Maruchan', 'Nissin'], 'Muy alta en sodio.'],
        ]],
        'Atún' => ['level' => 'recomendado', 'tip' => 'Buena proteína; el de agua tiene menos grasa.', 'options' => [
            ['En agua', 'recomendado', ['Dolores', 'Tuny', 'Herdez', 'Great Value', 'Kirkland Signature'], null],
            ['En aceite', 'moderado', ['Dolores', 'Tuny', 'Herdez', 'Great Value'], 'Más calorías.'],
        ]],
        'Café' => ['level' => 'moderado', 'tip' => 'El café solo está bien; lo que suma es el azúcar y la crema que le pones.', 'options' => [
            ['Molido o de grano', 'recomendado', ['Punta del Cielo', 'Legal', 'Combate', 'Garat', 'Kirkland Signature', 'Great Value'], null],
            ['Soluble', 'moderado', ['Nescafé Clásico', 'Dolca', 'Legal', 'Great Value'], null],
            ['Capuchino o con azúcar en polvo', 'ocasional', ['Nescafé Capuccino', 'Coffee Mate (sustituto de crema)'], 'Mucha azúcar y grasa.'],
        ]],
        'Avena' => ['level' => 'recomendado', 'tip' => 'Desayuno barato y con fibra; endúlzala con fruta.', 'options' => [
            ['Hojuelas naturales', 'recomendado', ['Quaker', '3 Minutos', 'Great Value', 'Member\'s Mark', 'a granel'], null],
            ['Instantánea saborizada', 'ocasional', ['Quaker sabores'], 'Trae azúcar añadida.'],
        ]],
        'Cereal' => ['level' => 'ocasional', 'tip' => 'La mayoría trae sello de azúcar. La avena natural es la mejor opción y más barata.', 'options' => [
            ['Avena o granola sin azúcar añadida', 'recomendado', ['Quaker', 'Great Value'], 'Revisa que no traiga sello de azúcar.'],
            ['De caja "integral" o "de fibra"', 'moderado', ['All-Bran', 'Special K', 'Fitness'], 'Revisa los sellos: varios traen azúcar.'],
            ['Azucarado o infantil', 'ocasional', ['Zucaritas', 'Choco Krispis', 'Froot Loops', 'Corn Pops'], 'Alto en azúcar.'],
        ]],
        'Puré de tomate' => ['level' => 'moderado', 'tip' => 'Cuando el jitomate está barato, licuarlo fresco es más sano y económico.', 'options' => [
            ['Natural', 'recomendado', ['Del Fuerte', 'Herdez', 'Great Value'], null],
            ['Condimentado', 'moderado', ['Del Fuerte condimentado', 'Herdez condimentado'], 'Más sodio.'],
        ]],
        'Consomé de pollo' => ['level' => 'ocasional', 'tip' => 'Muy alto en sodio. Mejor un caldo casero o sazona con ajo, cebolla y hierbas.', 'options' => [
            ['En polvo o cubo', 'ocasional', ['Knorr Suiza', 'Maggi', 'Great Value'], 'Úsalo en poca cantidad.'],
        ]],
        'Mayonesa' => ['level' => 'moderado', 'tip' => 'Úsala en poca cantidad; el aguacate es una buena alternativa.', 'options' => [
            ['Con aceite de oliva', 'moderado', ['McCormick con aceite de oliva', 'Hellmann\'s con aceite de oliva'], null],
            ['Regular', 'ocasional', ['McCormick', 'Hellmann\'s', 'Great Value'], 'Muy calórica.'],
        ]],
        'Chiles en lata' => ['level' => 'moderado', 'tip' => 'Traen bastante sodio; el chile fresco es mejor opción.', 'options' => [
            ['En lata', 'moderado', ['La Costeña', 'Herdez', 'San Marcos', 'Clemente Jacques', 'Great Value'], null],
        ]],
        'Galletas' => ['level' => 'ocasional', 'tip' => 'Casi todas traen sellos. Como colación, mejor fruta o un puño de cacahuates naturales.', 'options' => [
            ['Marías o integrales', 'moderado', ['Gamesa Marías', 'Cuétara María', 'Great Value'], null],
            ['Saladas', 'moderado', ['Saladitas', 'Ritz', 'Habaneras'], 'Revisa el sodio.'],
            ['Rellenas o con chocolate', 'ocasional', ['Emperador', 'Oreo', 'Chokis', 'Mamut'], 'Alto en azúcar y grasa.'],
        ]],

        // ---- Lácteos ----
        'Leche' => ['level' => 'recomendado', 'tip' => 'Para adultos, la descremada o semidescremada tiene menos grasa saturada.', 'options' => [
            ['Descremada o semidescremada', 'recomendado', ['Lala', 'Alpura', 'Santa Clara', 'Great Value', 'Member\'s Mark'], null],
            ['Deslactosada light', 'recomendado', ['Lala', 'Alpura', 'Santa Clara', 'Great Value'], 'Si te cae pesada la leche.'],
            ['Vegetal sin azúcar', 'recomendado', ['Silk', 'Ades'], 'Revisa que diga "sin azúcar".'],
            ['Entera', 'moderado', ['Lala', 'Alpura', 'Santa Clara', 'Great Value'], null],
            ['Saborizada', 'ocasional', ['Lala sabores', 'Hershey\'s', 'Nesquik'], 'Alta en azúcar.'],
        ]],
        'Queso' => ['level' => 'moderado', 'tip' => 'Los quesos frescos tienen menos grasa y sal que los madurados.', 'options' => [
            ['Panela o fresco', 'recomendado', ['Lala', 'NocheBuena', 'Esmeralda', 'Caperucita', 'Great Value'], null],
            ['Oaxaca o manchego', 'moderado', ['Lala', 'NocheBuena', 'Chilchota', 'Esmeralda'], null],
            ['Amarillo en rebanadas', 'ocasional', ['Kraft', 'FUD', 'Lala'], 'Muchas veces es "producto de queso" con aceite vegetal.'],
        ]],
        'Crema' => ['level' => 'moderado', 'tip' => 'El yogurt natural sustituye a la crema en muchos platillos.', 'options' => [
            ['Ácida o light', 'moderado', ['Lala', 'Alpura', 'Great Value'], null],
        ]],
        'Yogurt' => ['level' => 'recomendado', 'tip' => 'El natural sin azúcar es el mejor; ponle fruta picada.', 'options' => [
            ['Natural sin azúcar', 'recomendado', ['Lala', 'Danone', 'Alpura', 'Great Value'], null],
            ['Griego natural', 'recomendado', ['Oikos', 'Fage', 'Lala Griego'], 'Más proteína.'],
            ['Con fruta o bebible', 'ocasional', ['Yoplait', 'Danone', 'Activia', 'Lala'], 'Alto en azúcar.'],
        ]],
        'Mantequilla' => ['level' => 'moderado', 'tip' => 'Úsala poco. La margarina no es mejor opción.', 'options' => [
            ['Mantequilla', 'moderado', ['Gloria', 'Lala', 'Président', 'Chipilo', 'Kirkland Signature'], null],
            ['Margarina', 'ocasional', ['Primavera', 'Iberia'], null],
        ]],

        // ---- Carnes y salchichonería ----
        'Pollo' => ['level' => 'recomendado', 'tip' => 'Quita la piel para reducir la grasa.', 'options' => [
            ['Pechuga sin piel', 'recomendado', ['Bachoco', 'Pilgrim\'s', 'pollería', 'Member\'s Mark'], null],
            ['Pierna y muslo', 'moderado', ['Bachoco', 'Pilgrim\'s', 'pollería'], 'Más grasa, pero más barato.'],
            ['Empanizado o nuggets', 'ocasional', ['Bachoco', 'Pilgrim\'s', 'Great Value'], 'Procesado y frito.'],
        ]],
        'Pechuga de pollo' => ['level' => 'recomendado', 'tip' => 'Proteína magra; cocínala asada o al vapor.', 'options' => [
            ['Sin piel', 'recomendado', ['Bachoco', 'Pilgrim\'s', 'pollería', 'Member\'s Mark', 'Kirkland Signature'], null],
        ]],
        'Pescado' => ['level' => 'recomendado', 'tip' => 'Procura comer pescado una o dos veces por semana.', 'options' => [
            ['Filete de tilapia o basa', 'recomendado', ['pescadería', 'Great Value', 'Member\'s Mark'], null],
            ['Empanizado', 'ocasional', ['Great Value', 'Member\'s Mark'], 'Procesado y frito.'],
        ]],
        'Carne de res' => ['level' => 'moderado', 'tip' => 'La carne roja conviene limitarla a pocas veces por semana; elige cortes magros.', 'options' => [
            ['Cortes magros (bola, cuete, molida 90/10)', 'moderado', ['carnicería', 'SuKarne', 'Member\'s Mark'], null],
            ['Cortes con grasa (costilla, arrachera marinada)', 'ocasional', ['carnicería', 'SuKarne'], null],
        ]],
        'Carne de cerdo' => ['level' => 'moderado', 'tip' => 'El lomo es de los cortes con menos grasa.', 'options' => [
            ['Lomo', 'moderado', ['carnicería', 'Kekén', 'Member\'s Mark'], null],
            ['Chuleta, costilla o chicharrón', 'ocasional', ['carnicería', 'Kekén'], null],
        ]],
        'Jamón' => ['level' => 'ocasional', 'tip' => 'Las carnes procesadas conviene comerlas poco (la OMS las relaciona con cáncer colorrectal).', 'options' => [
            ['Pechuga de pavo baja en sodio', 'moderado', ['FUD', 'San Rafael', 'Zwan', 'Parma'], null],
            ['Jamón de cerdo', 'ocasional', ['FUD', 'San Rafael', 'Zwan', 'Chimex', 'Great Value'], 'Alto en sodio.'],
        ]],
        'Salchicha' => ['level' => 'ocasional', 'tip' => 'Carne procesada alta en sodio y grasa: solo de vez en cuando.', 'options' => [
            ['De pavo', 'ocasional', ['FUD', 'San Rafael', 'Zwan'], null],
            ['Viena o de cerdo', 'ocasional', ['FUD', 'Zwan', 'Chimex', 'Bafar', 'Great Value'], null],
        ]],

        // ---- Frutas y verduras ----
        'Jitomate' => self::FRESH, 'Cebolla' => self::FRESH, 'Papa' => self::FRESH, 'Chile' => self::FRESH, 'Limón' => self::FRESH,
        'Plátano' => self::FRESH, 'Manzana' => self::FRESH, 'Aguacate' => self::FRESH, 'Zanahoria' => self::FRESH,
        'Calabacita' => self::FRESH, 'Brócoli' => self::FRESH, 'Espinaca' => self::FRESH, 'Nopales' => self::FRESH,
        'Pepino' => self::FRESH, 'Naranja' => self::FRESH, 'Papaya' => self::FRESH,

        // ---- Bebidas ----
        'Agua purificada' => ['level' => 'recomendado', 'tip' => 'Tu mejor bebida. Rellenar el garrafón en una purificadora suele ser más barato.', 'options' => [
            ['Garrafón', 'recomendado', ['Bonafont', 'Ciel', 'Epura', 'Santorini', 'purificadora local'], null],
        ]],
        'Agua mineral' => ['level' => 'recomendado', 'tip' => 'Buena alternativa al refresco, sin azúcar.', 'options' => [
            ['Natural', 'recomendado', ['Topo Chico', 'Peñafiel', 'Ciel mineralizada', 'Great Value'], null],
        ]],
        'Refresco' => ['level' => 'ocasional', 'tip' => 'Una de las principales fuentes de azúcar. Prueba agua mineral o agua de fruta natural sin azúcar.', 'options' => [
            ['Agua mineral (en lugar de refresco)', 'recomendado', ['Topo Chico', 'Peñafiel'], null],
            ['Sin azúcar', 'moderado', ['Coca-Cola Sin Azúcar', 'Pepsi Black', 'Sidral Mundet sin azúcar'], 'Sin azúcar, pero con edulcorantes.'],
            ['Regular', 'ocasional', ['Coca-Cola', 'Pepsi', 'Jarritos', 'Sidral Mundet', 'Big Cola'], 'Alto en azúcar.'],
        ]],

        // ---- Limpieza y lavandería (sin semáforo de salud) ----
        'Detergente en polvo' => ['level' => null, 'tip' => 'Mide la dosis: usar de más no lava mejor y se acaba antes. Compara por kilo: el paquete grande casi siempre sale más barato.', 'options' => [
            ['Polvo', null, ['Ariel', 'Persil', 'Ace', 'Roma', 'Foca', 'Blanca Nieves', 'Great Value', "Member's Mark"], 'Para el uso diario, ropa blanca y de color.'],
            ['Polvo con suavizante', null, ['Ariel con toque de Downy', 'Bold 3'], 'Ahorra un paso, aunque suaviza menos que un suavizante aparte.'],
        ]],
        'Detergente líquido' => ['level' => null, 'tip' => 'Se disuelve mejor en agua fría y no deja polvo blanco en la ropa oscura.', 'options' => [
            ['Uso general', null, ['Ariel', 'Persil', 'Ace', 'Foca', 'Roma', 'Great Value', "Member's Mark"], null],
            ['Para ropa de color u oscura', null, ['Más Color', 'Más Oscura', 'Ariel Revitacolor'], 'Ayuda a que la ropa no se deslave.'],
        ]],
        'Detergente en cápsulas' => ['level' => null, 'tip' => 'Prácticas, pero suelen ser lo más caro por lavada. Guárdalas lejos de los niños.', 'options' => [
            ['Cápsulas', null, ['Ariel Pods'], null],
        ]],
        'Detergente para ropa delicada' => ['level' => null, 'tip' => 'Para ropa de bebé, lencería, lana y prendas que destiñen.', 'options' => [
            ['Delicada / bebé', null, ['Vel Rosita'], null],
        ]],
        'Suavizante de telas' => ['level' => null, 'tip' => 'El concentrado rinde más por lavada. No lo uses en toallas: absorben menos.', 'options' => [
            ['Suavizante', null, ['Downy', 'Suavitel', 'Ensueño', 'Great Value', "Member's Mark"], null],
        ]],
        'Quitamanchas' => ['level' => null, 'tip' => 'Aplícalo directo en la mancha antes de lavar. No lo mezcles con cloro.', 'options' => [
            ['Con oxígeno (polvo o gel)', null, ['Vanish', 'OxiClean', 'Great Value'], 'Sirve para blanca y de color.'],
        ]],
        'Blanqueador para ropa de color' => ['level' => null, 'tip' => 'Sin cloro: aviva los colores sin despintar.', 'options' => [
            ['Sin cloro', null, ['Clorox Ropa Color', 'Vanish', 'Great Value'], null],
        ]],
        'Aromatizante para ropa' => ['level' => null, 'tip' => 'Opcional: solo da olor; si buscas ahorrar, es lo primero que puedes quitar.', 'options' => [
            ['Perlas de fragancia', null, ['Downy', 'Suavitel'], null],
        ]],
        'Almidón para planchar' => ['level' => null, 'tip' => null, 'options' => [
            ['Almidón / apresto', null, ['Great Value'], 'Si usas otra marca, escríbela.'],
        ]],
        'Cloro' => ['level' => null, 'tip' => 'Nunca lo mezcles con amoniaco ni con otros limpiadores.', 'options' => [
            ['Cloro', null, ['Cloralex', 'Clorox', 'Great Value'], 'Para ropa blanca y para desinfectar; despinta la de color.'],
        ]],
        'Jabón de barra para ropa' => ['level' => null, 'tip' => null, 'options' => [
            ['Barra', null, ['Zote', 'Roma', 'Great Value'], 'Para tallar cuellos, puños y manchas.'],
        ]],
        'Lavatrastes' => ['level' => null, 'tip' => null, 'options' => [
            ['Líquido o pasta', null, ['Salvo', 'Axion', 'Dawn', 'Great Value'], null],
        ]],
        'Limpiador multiusos' => ['level' => null, 'tip' => null, 'options' => [
            ['Multiusos', null, ['Fabuloso', 'Pinol', 'Maestro Limpio', 'Great Value'], null],
        ]],
        'Desengrasante' => ['level' => null, 'tip' => null, 'options' => [
            ['Desengrasante', null, ['Mr. Músculo', 'Easy-Off', 'Great Value'], null],
        ]],
        'Esponjas / fibras' => ['level' => null, 'tip' => 'Cámbialas seguido: acumulan bacterias.', 'options' => [
            ['Fibra con esponja', null, ['Scotch-Brite', 'Great Value'], null],
        ]],
        'Bolsas para basura' => ['level' => null, 'tip' => null, 'options' => [
            ['Rollo', null, ['Glad', 'Great Value', 'Member\'s Mark'], null],
        ]],

        // ---- Higiene ----
        'Papel higiénico' => ['level' => null, 'tip' => 'Compara el precio por rollo (o por metro), no por paquete.', 'options' => [
            ['Paquete', null, ['Pétalo', 'Regio', 'Cottonelle', 'Suavel', 'Great Value', 'Kirkland Signature'], null],
        ]],
        'Servilletas' => ['level' => null, 'tip' => null, 'options' => [
            ['Paquete', null, ['Pétalo', 'Regio', 'Kleenex', 'Great Value'], null],
        ]],
        'Jabón de tocador' => ['level' => null, 'tip' => null, 'options' => [
            ['Barra', null, ['Dove', 'Palmolive', 'Escudo', 'Zest'], null],
        ]],
        'Shampoo' => ['level' => null, 'tip' => null, 'options' => [
            ['Shampoo', null, ['Head & Shoulders', 'Pantene', 'Sedal', 'Herbal Essences', 'Caprice', 'Savilé'], null],
        ]],
        'Gel para cabello' => ['level' => null, 'tip' => null, 'options' => [
            ['Gel', null, ['Ego', 'Moco de Gorila', 'Xiomara', 'Got2b', 'Garnier Fructis Style', 'Sedal'], null],
            ['Cera / pomada', null, ['Ego', 'Moco de Gorila', 'Got2b'], null],
        ]],
        'Pasta de dientes' => ['level' => 'recomendado', 'tip' => 'Que tenga flúor: es lo que protege contra las caries.', 'options' => [
            ['Con flúor', 'recomendado', ['Colgate', 'Crest', 'Oral-B', 'Sensodyne'], null],
        ]],
        'Desodorante' => ['level' => null, 'tip' => null, 'options' => [
            ['Desodorante', null, ['Rexona', 'Dove', 'Nivea', 'Axe', 'Old Spice', 'Speed Stick', 'Lady Speed Stick'], null],
        ]],
        'Toallas femeninas' => ['level' => null, 'tip' => null, 'options' => [
            ['Paquete', null, ['Saba', 'Kotex', 'Always', 'Naturella'], null],
        ]],
    ];

    /** Presentaciones comunes (varían por marca; se puede escribir otra). Los productos a granel por kilo no llevan. */
    public const SIZES = [
        'Tortillas' => ['500 g', '1 kg'],
        'Pan de caja' => ['chico', 'grande', 'jumbo'],
        'Tostadas' => ['paquete chico', 'paquete grande'],
        'Huevo' => ['12 piezas', '18 piezas', '30 piezas', '90 piezas'],
        'Arroz' => ['500 g', '900 g', '1 kg', '5 kg'],
        'Frijol' => ['500 g', '900 g', '1 kg', '5 kg'],
        'Lentejas' => ['500 g', '1 kg'],
        'Aceite' => ['500 ml', '850 ml', '946 ml', '1 L', '3 L', '5 L'],
        'Azúcar' => ['1 kg', '2 kg', '5 kg'],
        'Sal' => ['500 g', '1 kg'],
        'Pasta para sopa' => ['200 g', '500 g', '1 kg'],
        'Atún' => ['lata 130 g', 'lata 140 g', 'lata 295 g', '4 × 140 g'],
        'Café' => ['50 g', '100 g', '200 g', '400 g', '1 kg'],
        'Avena' => ['400 g', '800 g', '1 kg', '2 kg'],
        'Cereal' => ['300 g', '500 g', '750 g', '1 kg'],
        'Puré de tomate' => ['210 g', '1 kg'],
        'Consomé de pollo' => ['100 g', '225 g', '450 g'],
        'Mayonesa' => ['190 g', '390 g', '790 g'],
        'Chiles en lata' => ['105 g', '220 g', '380 g'],
        'Galletas' => ['paquete individual', 'paquete familiar'],
        'Leche' => ['1 L', '1.5 L', '6 × 1 L', '12 × 1 L'],
        'Queso' => ['200 g', '400 g', '1 kg'],
        'Crema' => ['200 ml', '450 ml', '900 ml'],
        'Yogurt' => ['125 g', '900 g', '1 kg'],
        'Mantequilla' => ['90 g', '225 g', '450 g'],
        'Jamón' => ['250 g', '500 g', '1 kg'],
        'Salchicha' => ['250 g', '500 g', '1 kg'],
        'Agua purificada' => ['1 L', '1.5 L', 'garrafón 20 L'],
        'Agua mineral' => ['355 ml', '600 ml', '1.5 L', '2 L'],
        'Refresco' => ['355 ml', '600 ml', '2 L', '2.5 L', '3 L'],
        'Detergente en polvo' => ['500 g', '1 kg', '2 kg', '3 kg', '5 kg', '9 kg'],
        'Detergente líquido' => ['830 ml', '1.8 L', '2.8 L', '4.65 L', '8.5 L'],
        'Detergente en cápsulas' => ['12 cápsulas', '26 cápsulas', '42 cápsulas', '81 cápsulas'],
        'Detergente para ropa delicada' => ['750 ml', '1.5 L', '3 L'],
        'Suavizante de telas' => ['850 ml', '1.3 L', '2.8 L', '5 L', '8.5 L'],
        'Quitamanchas' => ['450 g', '900 g', '1.5 kg', '450 ml', '1 L'],
        'Blanqueador para ropa de color' => ['1 L', '2 L', '3.8 L'],
        'Aromatizante para ropa' => ['285 g', '510 g'],
        'Almidón para planchar' => ['400 ml', '600 ml'],
        'Cloro' => ['250 ml', '500 ml', '950 ml', '1 L', '2 L', '3.75 L', '5 L'],
        'Jabón de barra para ropa' => ['200 g', '400 g'],
        'Lavatrastes' => ['500 ml', '750 ml', '1.1 L', '1.5 L'],
        'Limpiador multiusos' => ['500 ml', '1 L', '2 L', '5 L'],
        'Desengrasante' => ['500 ml', '650 ml'],
        'Esponjas / fibras' => ['1 pieza', '3 piezas', '6 piezas'],
        'Bolsas para basura' => ['10 bolsas', '20 bolsas', '50 bolsas'],
        'Papel higiénico' => ['4 rollos', '12 rollos', '18 rollos', '32 rollos'],
        'Servilletas' => ['100 piezas', '250 piezas', '500 piezas'],
        'Jabón de tocador' => ['1 pieza', '3 piezas', '8 piezas'],
        'Shampoo' => ['400 ml', '750 ml', '1 L'],
        'Gel para cabello' => ['100 g', '250 g', '500 g', '1 kg'],
        'Pasta de dientes' => ['75 ml', '100 ml', '150 ml', '3 × 100 ml'],
        'Desodorante' => ['1 pieza', '2 piezas'],
        'Toallas femeninas' => ['10 piezas', '32 piezas', '40 piezas'],
    ];

    /** Nivel de salud según la opción elegida ("Descremada · Lala" → nivel de "Descremada"); si no coincide, el del producto. */
    public static function levelFor(string $name, ?string $brand): ?string
    {
        $g = self::GUIDE[$name] ?? null;
        if (! $g) {
            return null;
        }
        if ($brand) {
            foreach ($g['options'] as $o) {
                if ($o[1] && ($brand === $o[0] || str_starts_with($brand, $o[0].' · '))) {
                    return $o[1];
                }
            }
        }
        return $g['level'];
    }

    /** Guía del producto (por nombre exacto del catálogo), con las opciones de la más a la menos saludable. */
    public static function for(string $name): ?array
    {
        $g = self::GUIDE[$name] ?? null;
        if (! $g) {
            return null;
        }
        $rank = ['recomendado' => 0, 'moderado' => 1, 'ocasional' => 2];
        $options = collect($g['options'])->map(fn ($o) => ['variant' => $o[0], 'level' => $o[1], 'brands' => $o[2], 'note' => $o[3]])
            ->sortBy(fn ($o) => $rank[$o['level']] ?? 3)->values()->all();

        return ['level' => $g['level'], 'tip' => $g['tip'], 'label_tip' => self::LABEL_TIP, 'options' => $options, 'sizes' => self::SIZES[$name] ?? []];
    }
}

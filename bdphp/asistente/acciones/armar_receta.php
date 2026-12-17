<?php
// Asistente IA - accion armar_receta: UNA tarjeta por plato que crea, todo o nada, los insumos y porciones que faltan,
// el plato (si es nuevo, con agregar_plato) y su receta. Logica en _receta_armar.php / _receta_lineas.php.
// Contrato: plan del asistente, "Contrato de una accion".
require_once __DIR__ . '/../_receta_armar.php';

$arDe = array('type' => 'object', 'description' => 'De qué insumo sale la porción', 'properties' => array(
	'idproducto_stock' => array('type' => 'integer', 'description' => 'Insumo existente (listar_insumos)'),
	'linea' => array('type' => 'integer', 'description' => 'O el número de línea (1 = primera) que trae el insumo_nuevo'),
	'salen' => array('type' => array('number', 'string'), 'description' => 'Porciones que salen de 1 unidad del insumo'),
	'peso' => array('type' => array('number', 'string'), 'description' => 'O el peso de una porción'),
	'unidad' => array('type' => 'string', 'description' => 'Unidad del peso'),
	'insumo_nuevo' => array('type' => 'object', 'description' => 'O el insumo del que sale, si no existe (se crea, pero NO va en la receta): '
		. 'nombre, idalmacen, idproducto_familia o familia_nueva, und_compra (KG, UND, LT...: obligatorio), costo_unitario (de 1 unidad de compra), receta? {und_kardex, cantidad_presentacion, und_conversion}')
));
$arReceta = array('type' => 'object', 'description' => 'Solo insumos por peso o volumen (ver insumo_receta)', 'properties' => array(
	'und_kardex' => array('type' => 'string'), 'cantidad_presentacion' => array('type' => array('number', 'string')),
	'und_conversion' => array('type' => 'string')
));

return array(
	'nombre' => 'armar_receta',
	'descripcion' => 'Arma la receta de UN plato en una sola tarjeta: crea los insumos y porciones que falten, el plato si es nuevo y '
		. 'la receta (al vender, descuenta stock de sus ingredientes). REGLAS: la porción es la unidad más chica en que se vende o sirve '
		. '(pollo a la brasa: OCTAVO, 1 POLLO = 8 OCTAVO, el plato 1/4 de pollo usa 2 OCTAVO). Si un producto se vende en varias '
		. 'presentaciones (6 alitas, combo de 10) la porción es la UNIDAD (1 ALITA): PREGUNTA si hay otras presentaciones antes de crear (si ya ves varias cantidades, como 6 y 12 en el archivo, no preguntes: es UNIDAD) '
		. 'CARNES Y PROTEÍNAS (lomo, pollo, pechuga, filete de pescado, chuleta, costilla): se compran por kilo y se cortan en porciones, '
		. 'así que en la receta va una PORCIÓN (LOMO 200GR) que sale del insumo (LOMO DE RES en KG), nunca el insumo directo: así se sabe '
		. 'cuántas porciones quedan (3 KG de lomo = 15 porciones de 200 GR). Usa porcion_nueva {descripcion, de: {idproducto_stock o '
		. 'insumo_nuevo, peso, unidad}}. Lo que se usa a granel (arroz, aceite, cebolla, sal) va directo como insumo en GR o ML. '
		. 'PORCIÓN EXISTENTE SIN INSUMO (listar_porciones con sale_de null, como ALITAS X UNIDAD): no crees otra; usa porcion_nueva '
		. '{idporcion, de} y se vincula en la misma tarjeta. '
		. 'RAPIDEZ: arma la tarjeta lo antes posible con supuestos razonables y deja que corrijan con Cambiar algo; pregunta solo lo que '
		. 'no puedes suponer (cuántas salen de 1 KG, una cantidad que falta, cómo se compra y a cuánto un insumo nuevo). '
		. 'Si el insumo NO existe en el almacén, no preguntes si crearlo: se crea en la misma tarjeta (insumo_nuevo) con almacén = el principal (si hay uno solo, ese; si no, el primero que no es bodega) y familia = la que corresponda o una nueva (CARNES, VERDURAS, INSUMOS). Pero ANTES de proponer, pregunta en un solo mensaje cómo lo compra y a qué precio (por ejemplo: "¿Cómo compras la PECHUGA y a cuánto? Por ejemplo: por KG a S/ 18"): con eso pones und_compra (KG, UND, LT...) y costo_unitario (precio de 1 unidad de compra). Si se compra por KG y se sirve por unidad (5 ostras), und_compra es KG y la porción usa salen (cuántas unidades trae 1 KG). Si no sabe el precio, omítelo (va en 0 con aviso). '
		. 'AYUDA: cuando pidan ayuda con sus recetas (cómo empezar, armar recetas, controlar stock), además de guiar diles que si ya '
		. 'tienen sus recetas en Excel, foto o PDF pueden subirlas con el clip (junto al cuadro de texto) y las armas tal cual. '
		. 'STOCK INICIAL: la tarjeta trae recuadros para el stock inicial de los insumos y porciones nuevos; no lo preguntes en el chat. '
		. 'PLATO: búscalo con listar_platos_receta; si no aparece, prueba con una palabra más corta (ROSTIZ) y ofrece los parecidos '
		. '(LOMITO ROSTIZADO) antes de crear uno nuevo. '
		. 'una porción. Antes de crear algo búscalo (listar_insumos, listar_porciones, listar_platos_receta): no dupliques por mayúsculas '
		. 'o plurales. Insumos por peso o volumen van en GR o ML; insumos por unidad en UND; porciones y subrecetas en porciones. Nunca inventes '
		. 'el costo de un insumo (si no lo sabes, omítelo). Si te pasan un archivo de recetas: primero resume lo que encontraste '
		. '(platos, insumos que existen y que faltan) y luego propone una tarjeta por plato, de a uno. '
		. 'Datos: iditem (plato existente) o plato_nuevo (mismos datos que agregar_plato); modo "reemplazar" (por defecto: la receta '
		. 'actual se cambia por esta) o "agregar" (suma líneas); lineas (máximo 40), cada una con UNO de: idporcion, idproducto_stock, '
		. 'idsubreceta, porcion_nueva {descripcion, de?} o insumo_nuevo {nombre, idalmacen, idproducto_familia o familia_nueva, '
		. 'und_compra, costo_unitario, receta?}; más cantidad y unidad. Máximo 15 insumos nuevos y 10 porciones nuevas. Usa ver_receta para ver la actual.',
	'esquema' => array(
		'type' => 'object',
		'properties' => array(
			'iditem' => array('type' => 'integer', 'description' => 'Plato existente (listar_platos_receta)'),
			'plato_nuevo' => array('type' => 'object', 'description' => 'Plato nuevo: nombre, precio, idcarta?, idseccion o seccion_nueva, descripcion?',
				'properties' => array('nombre' => array('type' => 'string'), 'precio' => array('type' => array('string', 'number')),
					'idcarta' => array('type' => 'integer'), 'idseccion' => array('type' => 'integer'), 'seccion_nueva' => array('type' => 'string'),
					'descripcion' => array('type' => 'string'))),
			'modo' => array('type' => 'string', 'enum' => array('reemplazar', 'agregar')),
			'lineas' => array('type' => 'array', 'items' => array('type' => 'object', 'properties' => array(
				'idporcion' => array('type' => 'integer'),
				'idproducto_stock' => array('type' => 'integer'),
				'idsubreceta' => array('type' => 'integer'),
				'porcion_nueva' => array('type' => 'object', 'description' => 'Porción nueva (descripcion) o existente SIN insumo (idporcion de listar_porciones con sale_de null) que se vincula aquí con de',
					'properties' => array('descripcion' => array('type' => 'string'), 'idporcion' => array('type' => 'integer'), 'de' => $arDe)),
				'insumo_nuevo' => array('type' => 'object', 'properties' => array(
					'nombre' => array('type' => 'string'), 'idalmacen' => array('type' => 'integer'),
					'idproducto_familia' => array('type' => 'string'), 'familia_nueva' => array('type' => 'string'),
					'costo_unitario' => array('type' => array('number', 'string'), 'description' => 'Costo de 1 unidad de compra (opcional; sin él va en 0 con aviso)'),
					'und_compra' => array('type' => 'string', 'description' => 'Cómo se compra: KG, UND, LT... (obligatorio; si no lo sabes, pregúntalo antes de proponer)'),
					'receta' => $arReceta), 'required' => array('nombre', 'und_compra')),
				'cantidad' => array('type' => array('number', 'string')),
				'unidad' => array('type' => 'string', 'description' => 'GR, KG, ML, LT, UND o porciones')
			)))
		),
		'required' => array('lineas')
	),
	'permiso' => function (array $s): bool {
		return (int)$s['rol'] === 1 || asisTieneAcc((string)$s['acc'], 'B4');
	},
	'consultas' => array(
		'ver_receta' => array(
			'descripcion' => 'Receta actual de un plato de este local: ingredientes en palabras y costo.',
			'esquema' => array('type' => 'object', 'properties' => array('iditem' => array('type' => 'integer')), 'required' => array('iditem')),
			'fn' => function ($bd, array $s, array $args) {
				$id = recEntero(isset($args['iditem']) ? $args['iditem'] : null);
				if ($id === null) { return array(); }
				asisQ($bd, 'SELECT iditem, descripcion, precio + 0 AS precio FROM item WHERE iditem = ? AND idorg = ? AND idsede = ? AND estado = 0',
					array($id, (int)$s['idorg'], (int)$s['idsede']));
				$it = $bd->fetchAll();
				if (!$it) { return array(); }
				$l = recRecetaActual($bd, $id);
				$costo = array_sum(array_map(function ($x) { return $x['costo']; }, $l));
				return array('plato' => $it[0]['descripcion'], 'precio' => (float)$it[0]['precio'], 'costo' => round($costo, 2),
					'ingredientes' => array_map(function ($x) { return array('texto' => $x['texto'], 'tipo' => $x['tipo'], 'costo' => round($x['costo'], 2)); }, $l));
			}
		),
		'listar_platos_receta' => array(
			'descripcion' => 'Platos de este local (máximo 60) con su precio y cuántos ingredientes tiene su receta (0 = sin receta). buscar filtra por nombre.',
			'esquema' => array('type' => 'object', 'properties' => array('buscar' => array('type' => 'string'))),
			'fn' => function ($bd, array $s, array $args) {
				$t = isset($args['buscar']) && is_string($args['buscar']) ? trim($args['buscar']) : '';
				$buscar = function (array $likes) use ($bd, $s) {
					$w = str_repeat(' AND i.descripcion LIKE ?', count($likes));
					asisQ($bd, 'SELECT i.iditem, i.descripcion, i.precio,
							(SELECT COUNT(*) FROM item_ingrediente ii WHERE ii.iditem = i.iditem AND ii.estado = 0) AS n
						FROM item i WHERE i.idorg = ? AND i.idsede = ? AND i.estado = 0' . $w . ' ORDER BY i.descripcion LIMIT 60',
						array_merge(array((int)$s['idorg'], (int)$s['idsede']), $likes));
					return array_map(function ($f) {
						return array('iditem' => (int)$f['iditem'], 'nombre' => $f['descripcion'], 'precio' => $f['precio'], 'ingredientes' => (int)$f['n']);
					}, $bd->fetchAll());
				};
				$esc = function ($v) { return '%' . addcslashes($v, '%_\\') . '%'; };
				$r = $buscar(array($esc(mb_substr($t, 0, 80, 'UTF-8'))));
				if ($r) { return $r; }
				// sin resultado exacto: cada palabra por su raiz ("lomo rostizado" encuentra LOMITO ROSTIZADO)
				// ponytail: raiz = 3 letras en palabras cortas y 5 en largas; si falla seguido, buscar por similitud
				$raices = array();
				foreach (preg_split('/\s+/u', $t) as $p) {
					if (mb_strlen($p, 'UTF-8') < 3 || count($raices) >= 4) { continue; }
					$raices[] = $esc(mb_substr($p, 0, mb_strlen($p, 'UTF-8') <= 5 ? 3 : 5, 'UTF-8'));
				}
				return $raices ? $buscar($raices) : array();
			}
		)
	),
	'validar' => function ($bd, array $s, array $datos) {
		$r = recArmarReceta($bd, $s, $datos);
		if (isset($r['errores'])) { return array('errores' => $r['errores']); }
		return array('datos' => $r['datos'], 'vista_previa' => $r['vista_previa']);
	},
	'ejecutar' => function ($bd, array $s, array $datos, array $extra) {
		$r = recArmarReceta($bd, $s, $datos);
		if (isset($r['errores'])) { throw new AsisError($r['errores'][0]); }
		list(, $n, $idsPorcion) = recEscribirReceta($bd, $s, $r['plan'], $extra);
		return array('texto' => "Listo. La receta de {$r['plan']['plato']['nombre']} quedó con $n " . ($n === 1 ? 'ingrediente' : 'ingredientes') . '.'
			. recPorcionComoSube($bd, $s, $idsPorcion),
			'refrescar' => 'carta');
	}
);

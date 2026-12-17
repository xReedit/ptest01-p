<?php
	// Combos (migracion 100): un plato con opciones no puede ir dentro de un combo, en los dos sentidos.
	// Spec: docs/superpowers/specs/2026-11-23-combos-plato-en-combo-design.md. Regla aprobada por el usuario 2026-12-08.
	// Lo incluyen bdphp/log_005.php (editor de opciones) y bdphp/log_100.php (Recetas). Solo constantes y funciones:
	// nada se ejecuta al incluirlo. La org y la sede las pasa quien llama (las de la sesion), nunca el request.
	// Las consultas van en constantes para que test/combos.sin_opciones.test.js las corra contra la BD.

	// Plato de la org/sede y titulo de su primer grupo de opciones activo (NULL si no tiene). Busqueda por PK.
	const COMBOS_SQL_PLATO_CON_OPCIONES = "SELECT i.descripcion AS plato, fn_item_grupo_opciones(i.iditem) AS grupo
		FROM item i
		WHERE i.iditem = ? AND i.idorg = ? AND i.idsede = ?";

	// El plato que recibe el grupo/opcion y los platos enlazados al grupo (si es compartido), cada uno con el combo
	// activo que lo contiene (0 si ninguno). La funcion va solo en el SELECT: se evalua una vez por fila (pocas filas).
	const COMBOS_SQL_PLATO_EN_COMBO = "SELECT p.descripcion AS plato, fn_combo_que_contiene(p.iditem) AS idcombo
		FROM item p
		WHERE p.iditem = ? AND p.idorg = ? AND p.idsede = ?
		UNION ALL
		SELECT p.descripcion, fn_combo_que_contiene(p.iditem)
		FROM item_subitem_content_detalle d
		INNER JOIN item p ON p.iditem = d.iditem AND p.idorg = ? AND p.idsede = ?
		WHERE d.iditem_subitem_content = ? AND d.estado = 0";

	const COMBOS_SQL_NOMBRE_ITEM = "SELECT descripcion FROM item WHERE iditem = ? AND idorg = ? AND idsede = ?";

	// Ronda 1 (decision del usuario): un grupo solo cuenta si tiene al menos una opcion activa. 1 fila si el grupo
	// (de la sede) tiene opciones activas. Indices: PK de item_subitem_content + item_subitem_iditem_subitem_content_IDX.
	const COMBOS_SQL_GRUPO_CON_OPCIONES = "SELECT 1
		FROM item_subitem_content ic
		INNER JOIN item_subitem s ON s.iditem_subitem_content = ic.iditem_subitem_content AND s.estado = 0
		WHERE ic.iditem_subitem_content = ? AND ic.idsede = ?
		LIMIT 1";

	/** true si el grupo $idcontent (de la sede $idsede) tiene al menos una opcion activa. */
	function xComboGrupoTieneOpciones($bd, $idcontent, $idsede) {
		$_idcontent = intval($idcontent);
		$_idsede = intval($idsede);
		if ($_idcontent <= 0) { return false; }
		$bd->prepare(COMBOS_SQL_GRUPO_CON_OPCIONES);
		$bd->bindParams('ii', $_idcontent, $_idsede);
		$bd->stmt->execute();
		return $bd->fetchColumn() !== null;
	}

	/**
	 * Sentido A: texto del rechazo si el plato $idref tiene un grupo de opciones activo con opciones activas; '' si no tiene
	 * (quien llama usa entonces su mensaje de siempre).
	 */
	function xComboMsjPlatoConOpciones($bd, $idref, $ido, $idsede) {
		$_idref = intval($idref);
		$_ido = intval($ido);
		$_idsede = intval($idsede);
		if ($_idref <= 0) { return ''; }
		$bd->prepare(COMBOS_SQL_PLATO_CON_OPCIONES);
		$bd->bindParams('iii', $_idref, $_ido, $_idsede);
		$bd->stmt->execute();
		$filas = $bd->fetchAll();
		if (!$filas || $filas[0]['grupo'] === null) { return ''; }
		return $filas[0]['plato'] . ' tiene opciones (' . $filas[0]['grupo'] . '). Agrega esas opciones como un grupo del combo.';
	}

	/**
	 * Sentido B: texto del rechazo si el plato $iditem (el que recibe un grupo compartido con opciones, op 805) o algun plato que usa el
	 * grupo $idcontent (al que se agrega una opcion, op 8; 0 si no aplica) esta dentro de un combo activo; '' si no.
	 * Para cualquier otro plato devuelve '' y el guardado sigue igual que antes.
	 */
	function xComboMsjPlatoEnCombo($bd, $iditem, $idcontent, $ido, $idsede) {
		$_iditem = intval($iditem);
		$_idcontent = intval($idcontent);
		$_ido = intval($ido);
		$_idsede = intval($idsede);
		$bd->prepare(COMBOS_SQL_PLATO_EN_COMBO);
		$bd->bindParams('iiiiii', $_iditem, $_ido, $_idsede, $_ido, $_idsede, $_idcontent);
		$bd->stmt->execute();
		$filas = $bd->fetchAll();
		foreach ($filas ? $filas : array() as $f) {
			$_idcombo = intval($f['idcombo']);
			if ($_idcombo <= 0) { continue; }
			$bd->prepare(COMBOS_SQL_NOMBRE_ITEM);
			$bd->bindParams('iii', $_idcombo, $_ido, $_idsede);
			$bd->stmt->execute();
			$combo = $bd->fetchColumn();
			return $f['plato'] . ' está dentro del combo ' . ($combo !== null ? $combo : '') . '. Un plato con opciones no puede ir dentro de un combo.';
		}
		return '';
	}

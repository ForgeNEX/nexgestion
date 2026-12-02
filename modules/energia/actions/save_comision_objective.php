<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_comisiones.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/_common.php';
if (!energia_table_exists($pdo, 'mod_energia_comisiones_objetivos')) return ['ok'=>false,'error'=>'Actualiza el módulo para gestionar objetivos.'];
$id=(int)($_POST['id']??0); $from=max(0,(int)($_POST['contratos_desde']??0)); $to=trim((string)($_POST['contratos_hasta']??'')); $to=$to===''?null:max($from,(int)$to);
$gerenciaId=max(0,(int)($_POST['gerencia_id']??0)); $supportsGerencia=energia_table_has_column($pdo,'mod_energia_comisiones_objetivos','gerencia_id');
if($supportsGerencia && $gerenciaId>0){$g=$pdo->prepare('SELECT id FROM mod_energia_gerencias WHERE id=? AND activa=1');$g->execute([$gerenciaId]);if(!$g->fetchColumn())return ['ok'=>false,'error'=>'La gerencia seleccionada no es válida.'];}
$guaranteed=round((float)($_POST['importe_garantizado']??0),2); $perContract=round((float)($_POST['comision_por_contrato']??0),2); $bonusInput=trim((string)($_POST['bonus_mant']??'')); $bonus=$bonusInput===''?null:round((float)$bonusInput,2);
if ($guaranteed < 0 || $perContract < 0 || ($bonus !== null && $bonus < 0)) return ['ok'=>false,'error'=>'Los importes del objetivo no pueden ser negativos.'];
$values=[$from,$to,$guaranteed,$perContract,$bonus,trim((string)($_POST['descripcion']??''))?:null,isset($_POST['activo'])?1:0];
try { if($id>0){$sql='UPDATE mod_energia_comisiones_objetivos SET contratos_desde=?, contratos_hasta=?'.($supportsGerencia?', gerencia_id=?':'').', importe_garantizado=?, comision_por_contrato=?, bonus_mant=?, descripcion=?, activo=? WHERE id=?';$params=$supportsGerencia?[$from,$to,$gerenciaId?:null,...array_slice($values,2),$id]:[...$values,$id];$stmt=$pdo->prepare($sql);$stmt->execute($params);}else{$columns='contratos_desde,contratos_hasta'.($supportsGerencia?',gerencia_id':'').',importe_garantizado,comision_por_contrato,bonus_mant,descripcion,activo';$params=$supportsGerencia?[$from,$to,$gerenciaId?:null,...array_slice($values,2)]:$values;$stmt=$pdo->prepare('INSERT INTO mod_energia_comisiones_objetivos ('.$columns.') VALUES ('.implode(',',array_fill(0,count($params),'?')).')');$stmt->execute($params);} return ['ok'=>true,'message'=>'Objetivo de comisión guardado.']; } catch(Throwable $e){error_log('[energia] save_comision_objective: '.$e->getMessage());return ['ok'=>false,'error'=>'No se pudo guardar el objetivo.'];}

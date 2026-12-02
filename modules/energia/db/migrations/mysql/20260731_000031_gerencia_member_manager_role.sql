-- Iberlux distingue miembros, líderes y gerentes dentro de cada gerencia.
-- Mantener el rol evita reducir la jerarquía al importar usuario_gerencias.
ALTER TABLE mod_energia_gerencia_miembros
  MODIFY COLUMN rol ENUM('gerente','lider','miembro') NOT NULL DEFAULT 'miembro';

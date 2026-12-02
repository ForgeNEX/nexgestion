ALTER TABLE mod_energia_gerencias
  ADD COLUMN director_user_id INT NULL AFTER descripcion,
  ADD KEY idx_mod_energia_gerencias_director (director_user_id);

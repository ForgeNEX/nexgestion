-- huerta_erp · Administración (RRHH, nóminas, documentos, evaluaciones). Maestro de personas: hue_trabajadores.
-- Paridad estricta con admin.install.sqlite.sql. Sin punto y coma dentro de literales.

-- Datos laborales ampliados 1:1 con hue_trabajadores (DNI, contrato, prueba, nacimiento, línea para no técnicos)
CREATE TABLE IF NOT EXISTS hue_rrhh_fichas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  dni VARCHAR(20),
  num_ss VARCHAR(40),
  fecha_nacimiento DATE,
  puesto VARCHAR(120),
  linea VARCHAR(20),
  tipo_contrato VARCHAR(30) NOT NULL DEFAULT 'indefinido',
  jornada VARCHAR(20) NOT NULL DEFAULT 'completa',
  fecha_fin_contrato DATE,
  fecha_fin_prueba DATE,
  fecha_baja DATE,
  motivo_baja VARCHAR(190),
  notas TEXT,
  updated_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hue_rrhh_fichas_trab (trabajador_id),
  KEY ix_hue_rrhh_fichas_dni (dni)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nóminas mensuales (fuente de COSTE REAL de personal para la rentabilidad). Importes en céntimos.
CREATE TABLE IF NOT EXISTS hue_nominas (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  periodo VARCHAR(7) NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'mensual',
  bruto_cents BIGINT NOT NULL DEFAULT 0,
  ss_trabajador_cents BIGINT NOT NULL DEFAULT 0,
  irpf_cents BIGINT NOT NULL DEFAULT 0,
  neto_cents BIGINT NOT NULL DEFAULT 0,
  ss_empresa_cents BIGINT NOT NULL DEFAULT 0,
  otros_costes_cents BIGINT NOT NULL DEFAULT 0,
  coste_empresa_cents BIGINT NOT NULL DEFAULT 0,
  horas_extra DECIMAL(10,2) NOT NULL DEFAULT 0,
  horas_extra_cents BIGINT NOT NULL DEFAULT 0,
  dietas_cents BIGINT NOT NULL DEFAULT 0,
  pdf_ruta VARCHAR(190),
  pdf_nombre VARCHAR(190),
  origen VARCHAR(20) NOT NULL DEFAULT 'manual',
  notas TEXT,
  created_by INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hue_nominas (trabajador_id, periodo, tipo),
  KEY ix_hue_nominas_periodo (periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documentos del trabajador (contrato, nómina, DNI, certificado, PRL, otros) con caducidad
CREATE TABLE IF NOT EXISTS hue_rrhh_documentos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  tipo VARCHAR(20) NOT NULL DEFAULT 'otro',
  nombre VARCHAR(190) NOT NULL,
  ruta VARCHAR(190) NOT NULL,
  fichero VARCHAR(190),
  mime VARCHAR(120),
  size_bytes INT NOT NULL DEFAULT 0,
  periodo VARCHAR(7),
  fecha_caducidad DATE,
  notas TEXT,
  subido_por INT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_hue_rrhh_docs_trab (trabajador_id, tipo),
  KEY ix_hue_rrhh_docs_cad (fecha_caducidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evaluaciones de desempeño + objetivos
CREATE TABLE IF NOT EXISTS hue_evaluaciones (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  trabajador_id INT NOT NULL,
  evaluador_user_id INT,
  evaluador_nombre VARCHAR(160),
  fecha DATE NOT NULL,
  periodo VARCHAR(60) NOT NULL,
  puntuacion INT NOT NULL DEFAULT 5,
  comentarios TEXT,
  plan_mejora TEXT,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_hue_evaluaciones_trab (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hue_evaluacion_objetivos (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  evaluacion_id INT NOT NULL,
  titulo VARCHAR(255) NOT NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'parcial',
  orden INT NOT NULL DEFAULT 0,
  KEY ix_hue_eval_obj_eval (evaluacion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id SERIAL PRIMARY KEY,
  nombre_completo VARCHAR(120) NOT NULL,
  usuario VARCHAR(40) NOT NULL UNIQUE,
  correo VARCHAR(120) NOT NULL UNIQUE,
  clave_hash VARCHAR(255) NOT NULL,
  telefono VARCHAR(30) DEFAULT NULL,
  direccion VARCHAR(220) DEFAULT NULL,
  rol VARCHAR(20) NOT NULL DEFAULT 'cliente' CHECK (rol IN ('cliente', 'admin')),
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  token_recuperacion VARCHAR(128) DEFAULT NULL,
  token_expira TIMESTAMP DEFAULT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS productos (
  id SERIAL PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  categoria VARCHAR(20) NOT NULL CHECK (categoria IN ('tradicional', 'especial', 'vegetariana', 'bebida')),
  descripcion TEXT NOT NULL,
  precio NUMERIC(10,2) NOT NULL,
  imagen_url VARCHAR(255) NOT NULL,
  disponible BOOLEAN NOT NULL DEFAULT TRUE,
  destacado BOOLEAN NOT NULL DEFAULT FALSE,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pedidos (
  id SERIAL PRIMARY KEY,
  usuario_id INT NOT NULL REFERENCES usuarios(id),
  total NUMERIC(10,2) NOT NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente', 'preparando', 'entregado', 'cancelado')),
  notas VARCHAR(255) DEFAULT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pedido_items (
  id SERIAL PRIMARY KEY,
  pedido_id INT NOT NULL REFERENCES pedidos(id) ON DELETE CASCADE,
  producto_id INT NOT NULL REFERENCES productos(id),
  cantidad INT NOT NULL,
  precio_unitario NUMERIC(10,2) NOT NULL
);

CREATE TABLE IF NOT EXISTS bitacora (
  id BIGSERIAL PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL,
  evento VARCHAR(80) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  detalle VARCHAR(255) DEFAULT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO usuarios (nombre_completo, usuario, correo, clave_hash, telefono, direccion, rol)
VALUES
  ('Administrador Andino', 'admin', 'admin@arepasandinas.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '0414-0000000', 'Local Principal', 'admin'),
  ('Cliente de Prueba', 'cliente1', 'cliente@arepasandinas.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '0424-1111111', 'Urb. Los Andes', 'cliente')
ON CONFLICT (correo) DO NOTHING;

INSERT INTO productos (nombre, slug, categoria, descripcion, precio, imagen_url, disponible, destacado)
VALUES
  ('Arepa Reina Andina', 'arepa-reina-andina', 'tradicional', 'Pollo desmechado, aguacate maduro y nata fresca.', 4.50, 'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=800&q=80', TRUE, TRUE),
  ('Arepa Páramo Real', 'arepa-paramo-real', 'especial', 'Carne mechada jugosa, queso blanco rallado y plátano maduro.', 5.50, 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=800&q=80', TRUE, TRUE),
  ('Arepa Cuajada y Papelón', 'arepa-cuajada-papelon', 'vegetariana', 'Queso fresco tierno con toque suave de melado de papelón.', 4.00, 'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=800&q=80', TRUE, TRUE),
  ('Chicha de Maíz Andina', 'chicha-maiz-andina', 'bebida', 'Bebida fría artesanal con canela y clavo.', 2.75, 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=800&q=80', TRUE, FALSE)
ON CONFLICT (slug) DO NOTHING;
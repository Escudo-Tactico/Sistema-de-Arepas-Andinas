CREATE DATABASE IF NOT EXISTS arepas_andinas
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE arepas_andinas;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre_completo VARCHAR(120) NOT NULL,
  usuario VARCHAR(40) NOT NULL UNIQUE,
  correo VARCHAR(120) NOT NULL UNIQUE,
  clave_hash VARCHAR(255) NOT NULL,
  telefono VARCHAR(30) DEFAULT NULL,
  direccion VARCHAR(220) DEFAULT NULL,
  rol ENUM('cliente', 'admin') NOT NULL DEFAULT 'cliente',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  token_recuperacion VARCHAR(128) DEFAULT NULL,
  token_expira DATETIME DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS productos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
  categoria ENUM('tradicional', 'especial', 'vegetariana', 'bebida') NOT NULL,
  descripcion TEXT NOT NULL,
  precio DECIMAL(10,2) NOT NULL,
  imagen_url VARCHAR(255) NOT NULL,
  disponible TINYINT(1) NOT NULL DEFAULT 1,
  destacado TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pedidos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  estado ENUM('pendiente', 'preparando', 'entregado', 'cancelado') NOT NULL DEFAULT 'pendiente',
  notas VARCHAR(255) DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pedidos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pedido_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pedido_id INT UNSIGNED NOT NULL,
  producto_id INT UNSIGNED NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  precio_unitario DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_items_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_producto FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bitacora (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario VARCHAR(60) NOT NULL,
  evento VARCHAR(80) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  detalle VARCHAR(255) DEFAULT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Clave inicial para datos semilla: Admin123!
INSERT INTO usuarios (nombre_completo, usuario, correo, clave_hash, telefono, direccion, rol)
VALUES
  ('Administrador Andino', 'admin', 'admin@arepasandinas.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '0414-0000000', 'Local Principal', 'admin'),
  ('Cliente de Prueba', 'cliente1', 'cliente@arepasandinas.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '0424-1111111', 'Urb. Los Andes', 'cliente')
ON DUPLICATE KEY UPDATE correo = VALUES(correo);

INSERT INTO productos (nombre, slug, categoria, descripcion, precio, imagen_url, disponible, destacado)
VALUES
  ('Arepa Reina Andina', 'arepa-reina-andina', 'tradicional', 'Pollo desmechado, aguacate maduro y nata fresca.', 4.50, 'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=800&q=80', 1, 1),
  ('Arepa Páramo Real', 'arepa-paramo-real', 'especial', 'Carne mechada jugosa, queso blanco rallado y plátano maduro.', 5.50, 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=800&q=80', 1, 1),
  ('Arepa Cuajada y Papelón', 'arepa-cuajada-papelon', 'vegetariana', 'Queso fresco tierno con toque suave de melado de papelón.', 4.00, 'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=800&q=80', 1, 1),
  ('Chicha de Maíz Andina', 'chicha-maiz-andina', 'bebida', 'Bebida fría artesanal con canela y clavo.', 2.75, 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=800&q=80', 1, 0)
ON DUPLICATE KEY UPDATE precio = VALUES(precio);
-- Mejora del diseño de la base de datos "tienda" (versión 2)
--
-- Ejecutar SOLO en WEB1 (el maestro):   sudo mariadb < tienda_v2.sql
-- Los cambios se replican solos a WEB2. Nunca ejecutar este archivo en WEB2.
-- Se puede ejecutar más de una vez: no borra datos ni duplica registros.

CREATE DATABASE IF NOT EXISTS tienda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tienda;

-- 1) Clientes: se conserva la tabla y sus datos; se agregan columnas.
CREATE TABLE IF NOT EXISTS clientes (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

ALTER TABLE clientes ENGINE=InnoDB;
ALTER TABLE clientes CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE clientes
  MODIFY nombre VARCHAR(80) NOT NULL,
  ADD COLUMN IF NOT EXISTS correo    VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS ciudad    VARCHAR(60)  NULL,
  ADD COLUMN IF NOT EXISTS creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Correo de ejemplo para los clientes que no tienen uno.
UPDATE clientes
   SET correo = CONCAT(LOWER(REPLACE(nombre, ' ', '.')), '@ejemplo.com')
 WHERE correo IS NULL;

-- 2) Productos
CREATE TABLE IF NOT EXISTS productos (
  id     INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80)   NOT NULL,
  precio DECIMAL(10,2) NOT NULL CHECK (precio >= 0),
  stock  INT           NOT NULL DEFAULT 0 CHECK (stock >= 0),
  UNIQUE KEY uq_producto_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO productos (nombre, precio, stock) VALUES
  ('Teclado mecánico',    899.00, 25),
  ('Ratón inalámbrico',   349.50, 40),
  ('Monitor 24 pulgadas', 3299.00, 12),
  ('Memoria USB 64 GB',   159.00, 80),
  ('Cable HDMI 2 m',       99.00, 60);

-- 3) Pedidos: relacionan un cliente con un producto.
CREATE TABLE IF NOT EXISTS pedidos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id  INT NOT NULL,
  producto_id INT NOT NULL,
  cantidad    INT NOT NULL CHECK (cantidad BETWEEN 1 AND 100),
  fecha       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pedidos_cliente  (cliente_id),
  KEY idx_pedidos_producto (producto_id),
  CONSTRAINT fk_pedido_cliente  FOREIGN KEY (cliente_id)  REFERENCES clientes (id),
  CONSTRAINT fk_pedido_producto FOREIGN KEY (producto_id) REFERENCES productos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedidos de ejemplo (cliente 1 con producto 1, cliente 2 con producto 2, etc.).
INSERT INTO pedidos (cliente_id, producto_id, cantidad)
SELECT c.id, p.id, 1 + (c.id MOD 3)
  FROM clientes c
  JOIN productos p ON p.id = c.id
 WHERE NOT EXISTS (
         SELECT 1 FROM pedidos x
          WHERE x.cliente_id = c.id AND x.producto_id = p.id
       );

-- 4) Permisos del usuario de la página (solo leer y registrar pedidos).
GRANT SELECT, INSERT ON tienda.* TO 'app'@'%';
FLUSH PRIVILEGES;

-- 5) Verificación
SHOW TABLES;
SELECT 'clientes' AS tabla, COUNT(*) AS filas FROM clientes
UNION ALL SELECT 'productos', COUNT(*) FROM productos
UNION ALL SELECT 'pedidos',   COUNT(*) FROM pedidos;

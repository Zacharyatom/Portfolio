-- SQLite inventory reporting practice using fictional data.
PRAGMA foreign_keys = ON;
CREATE TABLE categories(id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE);
CREATE TABLE products(
  id INTEGER PRIMARY KEY, category_id INTEGER NOT NULL REFERENCES categories(id),
  sku TEXT NOT NULL UNIQUE, name TEXT NOT NULL,
  quantity INTEGER NOT NULL CHECK(quantity >= 0),
  reorder_level INTEGER NOT NULL CHECK(reorder_level >= 0),
  price_cents INTEGER NOT NULL CHECK(price_cents >= 0)
);
INSERT INTO categories VALUES
(1,'Accessories'),
(2,'Displays'),
(3,'Cables'),
(4,'Networking'),
(5,'Peripherals'),
(6,'Storage');
INSERT INTO products VALUES
(1,1,'KEY-01','Keyboard',18,5,4999),
(2,1,'DOCK-01','Docking station',1,4,8999),
(3,2,'MON-01','Monitor',2,5,24999),
(4,3,'USB-01','USB cable',42,10,1299),
(5,2,'MON-02','Ultrawide monitor',5,3,34999),
(6,1,'STAND-01','Monitor stand',9,3,3999),
(7,3,'HDMI-01','HDMI cable',7,8,1499),
(8,4,'SW-01','Network switch',12,4,5999),
(9,4,'RT-01','Wireless router',3,3,8999),
(10,5,'MOUSE-01','Wireless mouse',24,8,2999),
(11,5,'CAM-01','Webcam',0,4,4999),
(12,5,'HSET-01','USB headset',14,5,3999),
(13,3,'ETH-01','Ethernet cable',35,10,999),
(14,1,'HUB-01','USB-C hub',6,5,4499);
CREATE INDEX idx_products_category ON products(category_id);

-- Reorder queue.
SELECT sku,name,quantity,reorder_level,reorder_level-quantity AS shortfall
FROM products WHERE quantity <= reorder_level ORDER BY shortfall DESC,sku;

-- Inventory value by category, including empty categories.
SELECT c.name,COUNT(p.id) AS product_count,COALESCE(SUM(p.quantity),0) AS units,
       COALESCE(SUM(p.quantity*p.price_cents),0)/100.0 AS stock_value
FROM categories c LEFT JOIN products p ON p.category_id=c.id
GROUP BY c.id,c.name ORDER BY stock_value DESC;

-- Share of total stock value.
WITH totals AS (
 SELECT SUM(quantity*price_cents) AS total_cents FROM products
)
SELECT sku,name,quantity*price_cents/100.0 AS stock_value,
       ROUND(100.0*quantity*price_cents/NULLIF(total_cents,0),2) AS value_pct
FROM products CROSS JOIN totals ORDER BY stock_value DESC;

-- Restock transaction; roll back to keep demo data reproducible.
BEGIN;
UPDATE products SET quantity=quantity+5 WHERE sku='DOCK-01';
SELECT sku,quantity FROM products WHERE sku='DOCK-01';
ROLLBACK;

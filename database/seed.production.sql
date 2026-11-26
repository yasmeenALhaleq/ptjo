-- PTjo production seed (run after schema.mysql.sql on a LIVE site).
-- Only the reference data the app needs. Unlike seed.mysql.sql it adds NO demo
-- users, wallets, bounties or reports.

INSERT INTO service_offerings (code, label, icon, sort_order) VALUES
  ('network', 'Network Testing',    'fa-network-wired', 1),
  ('ad',      'Active Directory',   'fa-users-cog',     2),
  ('cloud',   'Cloud Testing',      'fa-cloud',         3),
  ('webapp',  'Web App Testing',    'fa-globe',         4),
  ('mobile',  'Mobile App Testing', 'fa-mobile-alt',    5),
  ('api',     'API Testing',        'fa-cube',          6),
  ('iot',     'IoT Testing',        'fa-wifi',          7)
ON DUPLICATE KEY UPDATE
  label      = VALUES(label),
  icon       = VALUES(icon),
  sort_order = VALUES(sort_order);

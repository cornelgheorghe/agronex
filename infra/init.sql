CREATE TABLE entries (id INT AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(40) NOT NULL, owner VARCHAR(190) NOT NULL, title VARCHAR(200) NOT NULL, body TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE views (id INT AUTO_INCREMENT PRIMARY KEY, organization_id INT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
INSERT INTO entries(kind,owner,title,body) VALUES ('forum','demo@agrohub.ro','Tehnologii agricole','Ce soluții de monitorizare a culturilor folosiți?'),('forum','demo@agrohub.ro','Subvenții','Discuții despre pregătirea dosarelor.');

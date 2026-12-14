-- Epocile istorice de bază (periodizare didactică, adaptată istoriografiei românești; administratorul o poate modifica din aplicație). Intervalele sunt exprimate în ani (anii î.Hr. sunt negativi) și acoperă
-- toată axa timpului, deci orice dată de exponat poate fi încadrată automat.

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Preistorie', 'preistorie', -1000000, -3001, 'De la primele urme de locuire până la apariția scrisului și a primelor state.');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Antichitate', 'antichitate', -3000, 475, 'De la primele civilizații scrise până la căderea Imperiului Roman de Apus.');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Evul Mediu', 'evul-mediu', 476, 1600, 'De la căderea Imperiului Roman de Apus până spre sfârșitul secolului al XVI-lea, perioada statelor medievale și a cetăților (în spațiul românesc, evul mediu se prelungește până aproape de 1600).');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Epoca modernă', 'epoca-moderna', 1601, 1917, 'De la începutul secolului al XVII-lea până la Primul Război Mondial, inclusiv perioada Basarabiei în cadrul Imperiului Rus (1812–1917).');

INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES
('Epoca contemporană', 'epoca-contemporana', 1918, 9999, 'De la Marea Unire și perioada interbelică până în prezent.');

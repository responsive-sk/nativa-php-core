DROP TABLE IF EXISTS bench_item;
CREATE TABLE bench_item (
    id INT NOT NULL AUTO_INCREMENT,
    value VARCHAR(191) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB AUTO_INCREMENT=2;
INSERT INTO bench_item (id, value) VALUES (1, 'one row');
ALTER TABLE bench_item AUTO_INCREMENT = 2;
DROP TABLE IF EXISTS bench_page_item;
CREATE TABLE bench_page_item (
    id INT NOT NULL,
    label VARCHAR(191) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB;
INSERT INTO bench_page_item (id, label) VALUES (1, 'item-01');
INSERT INTO bench_page_item (id, label) VALUES (2, 'item-02');
INSERT INTO bench_page_item (id, label) VALUES (3, 'item-03');
INSERT INTO bench_page_item (id, label) VALUES (4, 'item-04');
INSERT INTO bench_page_item (id, label) VALUES (5, 'item-05');
INSERT INTO bench_page_item (id, label) VALUES (6, 'item-06');
INSERT INTO bench_page_item (id, label) VALUES (7, 'item-07');
INSERT INTO bench_page_item (id, label) VALUES (8, 'item-08');
INSERT INTO bench_page_item (id, label) VALUES (9, 'item-09');
INSERT INTO bench_page_item (id, label) VALUES (10, 'item-10');
INSERT INTO bench_page_item (id, label) VALUES (11, 'item-11');
INSERT INTO bench_page_item (id, label) VALUES (12, 'item-12');
INSERT INTO bench_page_item (id, label) VALUES (13, 'item-13');
INSERT INTO bench_page_item (id, label) VALUES (14, 'item-14');
INSERT INTO bench_page_item (id, label) VALUES (15, 'item-15');
INSERT INTO bench_page_item (id, label) VALUES (16, 'item-16');
INSERT INTO bench_page_item (id, label) VALUES (17, 'item-17');
INSERT INTO bench_page_item (id, label) VALUES (18, 'item-18');
INSERT INTO bench_page_item (id, label) VALUES (19, 'item-19');
INSERT INTO bench_page_item (id, label) VALUES (20, 'item-20');

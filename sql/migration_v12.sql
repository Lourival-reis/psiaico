-- Migration v12: Campo finalidade na declaração
ALTER TABLE atestados ADD COLUMN finalidade VARCHAR(200) NULL AFTER tipo;

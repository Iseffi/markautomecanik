-- Copyright (C) 2026 Michel L'Hostis
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.
--
-- Checkbox extra fields already exchanged with Webmecanik, per contact / third party (ids only).

CREATE TABLE llx_markautomecanik_fieldmark(
	rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	element_type  varchar(16) NOT NULL,
	fk_object     integer NOT NULL,
	fieldkey      varchar(64) NOT NULL
) ENGINE=innodb;

ALTER TABLE `ukv_payments` ADD INDEX `date_visible` (`date`, `visible`);
ALTER TABLE `taskman` ADD KEY `status_startdate` (`status`, `startdate`);
ALTER TABLE `photostorage` ADD KEY `scope_item` (`scope`, `item`);
ALTER TABLE `wh_out` ADD KEY `desttype_destparam` (`desttype`, `destparam`);
ALTER TABLE `zbssclog` ADD INDEX `login` (`login`);
ALTER TABLE `payments` ADD INDEX `note_date` (`note`, `date`);
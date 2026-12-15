#
# Tracked uploads: the fields are generated from the TCA (Configuration/TCA/tx_uppload_upload.php), only the indexes
# are defined here.
#
CREATE TABLE tx_uppload_upload (
	KEY file (file),
	KEY url_hash (url_hash),
	KEY crdate (crdate)
);

-- database/seed.sql
-- Run AFTER schema.sql. Then run set_demo_passwords.php once.
-- Dates use CURDATE()/NOW() so "expiring soon" and "expired" stay true
-- whenever you load the data.

USE smart_food_rescue_db;
SET time_zone = '+06:00';

INSERT INTO Users (user_id, name, email, password_hash, phone, role, account_status) VALUES
(1, 'System Admin',          'admin@foodrescue.test',      'PLACEHOLDER', '01700000001', 'ADMIN',     'ACTIVE'),
(2, 'Dhaka Fresh Bakery',    'bakery@foodrescue.test',     'PLACEHOLDER', '01700000002', 'BUSINESS',  'ACTIVE'),
(3, 'Spice Garden',          'restaurant@foodrescue.test', 'PLACEHOLDER', '01700000003', 'BUSINESS',  'ACTIVE'),
(4, 'Annapurna Food Aid',    'org1@foodrescue.test',       'PLACEHOLDER', '01700000004', 'ORG',       'ACTIVE'),
(5, 'Dhaka Youth Volunteers','org2@foodrescue.test',       'PLACEHOLDER', '01700000005', 'ORG',       'ACTIVE'),
(6, 'Tanvir Rahman',         'vol1@foodrescue.test',       'PLACEHOLDER', '01700000006', 'VOLUNTEER', 'ACTIVE'),
(7, 'Nusrat Jahan',          'vol2@foodrescue.test',       'PLACEHOLDER', '01700000007', 'VOLUNTEER', 'ACTIVE'),
(8, 'Sabbir Hasan',          'vol3@foodrescue.test',       'PLACEHOLDER', '01700000008', 'VOLUNTEER', 'ACTIVE');

INSERT INTO Businesses (business_id, user_id, business_name, business_type, address, license_number, verification_status) VALUES
(1, 2, 'Dhaka Fresh Bakery', 'BAKERY',     'House 12, Road 5, Dhanmondi, Dhaka', 'TRD-2024-0101', 'APPROVED'),
(2, 3, 'Spice Garden',       'RESTAURANT', 'Plot 8, Gulshan Avenue, Dhaka',      'TRD-2024-0202', 'APPROVED');

INSERT INTO Organizations (organization_id, user_id, organization_name, organization_type, registration_number, address, contact_number, verification_status) VALUES
(1, 4, 'Annapurna Food Aid',     'NGO',           'NGO-REG-5521', 'Section 10, Mirpur, Dhaka', '01700000004', 'APPROVED'),
(2, 5, 'Dhaka Youth Volunteers', 'VOLUNTEER_ORG', 'VOL-REG-3310', 'Mohammadpur, Dhaka',        '01700000005', 'APPROVED');

INSERT INTO Organization_Members (organization_id, user_id, member_role) VALUES
(1, 4, 'MANAGER'),
(2, 5, 'MANAGER'),
(1, 6, 'VOLUNTEER'),
(1, 7, 'VOLUNTEER'),
(2, 8, 'VOLUNTEER');

INSERT INTO Volunteers (volunteer_id, user_id, availability, address, emergency_contact) VALUES
(1, 6, 'AVAILABLE', 'Mirpur 11, Dhaka',   '01800000006'),
(2, 7, 'AVAILABLE', 'Uttara Sector 7',    '01800000007'),
(3, 8, 'AVAILABLE', 'Mohammadpur, Dhaka', '01800000008');

INSERT INTO Beneficiaries (beneficiary_id, organization_id, name, phone, address, family_size, location) VALUES
(1, 1, 'Rahima Begum',   '01911000001', 'Korail Slum, Gulshan',   4, 'Gulshan'),
(2, 1, 'Abdul Karim',    '01911000002', 'Kamrangirchar, Dhaka',   5, 'Kamrangirchar'),
(3, 1, 'Salma Khatun',   '01911000003', 'Mirpur 10 Bastee',       3, 'Mirpur'),
(4, 1, 'Jamal Uddin',    '01911000004', 'Karail, Mohakhali',      6, 'Mohakhali'),
(5, 1, 'Nasima Akter',   '01911000005', 'Mirpur 12 Colony',       2, 'Mirpur'),
(6, 1, 'Rafiq Mia',      '01911000006', 'Hazaribagh, Dhaka',      4, 'Hazaribagh'),
(7, 1, 'Shirin Sultana', '01911000007', 'Tejgaon Railway Colony', 5, 'Tejgaon'),
(8, 1, 'Kamal Hossain',  '01911000008', 'Bhashantek Slum',        3, 'Bhashantek'),
(9, 1, 'Fatema Begum',   '01911000009', 'Jurain, Dhaka',          7, 'Jurain'),
(10,1, 'Anwar Hossain',  '01911000010', 'Demra, Dhaka',           4, 'Demra');

INSERT INTO Food_Categories (category_id, category_name, description) VALUES
(1, 'Bakery',              'Bread, cakes, buns'),
(2, 'Cooked Meals',        'Ready-to-eat meals'),
(3, 'Dairy',               'Yogurt, milk products'),
(4, 'Fruits & Vegetables', 'Fresh produce'),
(5, 'Packaged Food',       'Biscuits, snacks, packaged items');

INSERT INTO Food_Products (product_id, business_id, category_id, product_name, description, unit) VALUES
(1, 1, 1, 'White Bread',        'Sliced sandwich loaf',      'loaf'),
(2, 1, 1, 'Chocolate Cake',     'Whole chocolate cake',      'piece'),
(3, 1, 5, 'Butter Cookies',     'Packed butter cookies',     'pack'),
(4, 1, 1, 'Fruit Bun',          'Sweet bun with fruit',      'piece'),
(5, 2, 2, 'Chicken Biryani',    'Plate of chicken biryani',  'plate'),
(6, 2, 2, 'Vegetable Khichuri', 'Plate of khichuri',         'plate'),
(7, 2, 3, 'Sweet Yogurt (Doi)', 'Cup of sweet yogurt',       'cup'),
(8, 2, 4, 'Fruit Salad',        'Seasonal fruit salad bowl', 'bowl');

INSERT INTO Inventory_Batches
(batch_id, product_id, batch_number, quantity, purchase_price, selling_price, manufactured_at, expiry_date, date_type, storage_condition, batch_status) VALUES
(1, 1, 'BR-001', 50,  30,  40,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  DATE_ADD(CURDATE(), INTERVAL 1 DAY),  'EXPIRY',      'Room temperature', 'AVAILABLE'),
(2, 2, 'CK-001', 20, 250, 400,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  DATE_ADD(CURDATE(), INTERVAL 2 DAY),  'EXPIRY',      'Cool place',       'AVAILABLE'),
(3, 3, 'CO-001', 100, 20,  35,  DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'EXPIRY',      'Dry place',        'AVAILABLE'),
(4, 4, 'BN-001', 40,  15,  25,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  DATE_ADD(CURDATE(), INTERVAL 3 DAY),  'BEST_BEFORE', 'Room temperature', 'AVAILABLE'),
(5, 5, 'BI-001', 30, 120, 200,  CURDATE(),                            DATE_ADD(CURDATE(), INTERVAL 1 DAY),  'SAFE_UNTIL',  'Hot box',          'AVAILABLE'),
(6, 6, 'KH-001', 25,  80, 130,  CURDATE(),                            DATE_ADD(CURDATE(), INTERVAL 1 DAY),  'SAFE_UNTIL',  'Hot box',          'AVAILABLE'),
(7, 7, 'DO-001', 60,  25,  40,  DATE_SUB(CURDATE(), INTERVAL 3 DAY),  DATE_ADD(CURDATE(), INTERVAL 2 DAY),  'EXPIRY',      'Refrigerated',     'AVAILABLE'),
(8, 8, 'FS-001', 15,  60, 100,  DATE_SUB(CURDATE(), INTERVAL 1 DAY),  DATE_ADD(CURDATE(), INTERVAL 1 DAY),  'BEST_BEFORE', 'Refrigerated',     'AVAILABLE'),
(9, 1, 'BR-000', 20,  30,  40,  DATE_SUB(CURDATE(), INTERVAL 6 DAY),  DATE_SUB(CURDATE(), INTERVAL 2 DAY),  'EXPIRY',      'Room temperature', 'EXPIRED'),
(10,3, 'CO-002', 80,  20,  35,  DATE_SUB(CURDATE(), INTERVAL 5 DAY),  DATE_ADD(CURDATE(), INTERVAL 90 DAY), 'EXPIRY',      'Dry place',        'AVAILABLE');

INSERT INTO Production_Records (production_id, product_id, production_date, quantity_produced, safe_until, storage_condition) VALUES
(1, 5, DATE_SUB(NOW(), INTERVAL 3 HOUR), 40, DATE_ADD(NOW(), INTERVAL 8 HOUR), 'Hot box'),
(2, 1, DATE_SUB(NOW(), INTERVAL 5 HOUR), 60, DATE_ADD(NOW(), INTERVAL 2 DAY),  'Room temperature');

INSERT INTO Sales_Records (production_id, quantity_sold, unit_price, total_amount, sale_date) VALUES
(1, 10, 200, 2000, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 15,  40,  600, DATE_SUB(NOW(), INTERVAL 1 HOUR));

INSERT INTO Waste_Records (batch_id, production_id, wasted_quantity, waste_reason, waste_date, remarks) VALUES
(9, NULL, 5, 'EXPIRED', DATE_SUB(NOW(), INTERVAL 1 DAY), 'Batch passed expiry date');

INSERT INTO Food_Listings
(listing_id, business_id, product_id, batch_id, production_id, listing_type, quantity, original_price, discounted_price, safe_until, listing_status) VALUES
(1, 1, 1, 1, NULL, 'DONATION',        20,  40,   0, DATE_ADD(NOW(), INTERVAL 1 DAY),   'COMPLETED'),
(2, 2, 5, 5, NULL, 'DONATION',        15, 200,   0, DATE_ADD(NOW(), INTERVAL 10 HOUR), 'RESERVED'),
(3, 1, 2, 2, NULL, 'DISCOUNTED_SALE', 10, 400, 200, DATE_ADD(NOW(), INTERVAL 2 DAY),   'AVAILABLE');

INSERT INTO Food_Requests (request_id, listing_id, organization_id, requested_quantity, request_status) VALUES
(1, 1, 1, 20, 'COMPLETED'),
(2, 2, 2, 15, 'APPROVED'),
(3, 3, 1,  5, 'PENDING');

INSERT INTO Listing_Status_History (listing_id, old_status, new_status, changed_by) VALUES
(1, NULL,        'AVAILABLE', 2),
(1, 'AVAILABLE', 'RESERVED',  2),
(1, 'RESERVED',  'COMPLETED', 4),
(2, NULL,        'AVAILABLE', 3),
(2, 'AVAILABLE', 'RESERVED',  3),
(3, NULL,        'AVAILABLE', 2);

INSERT INTO Deliveries
(delivery_id, request_id, volunteer_id, delivery_quantity, pickup_location, delivery_location, assigned_at, pickup_time, delivery_time, delivery_status) VALUES
(1, 1, 1, 20, 'House 12, Road 5, Dhanmondi, Dhaka', 'Section 10, Mirpur, Dhaka',
 DATE_SUB(NOW(), INTERVAL 5 HOUR), DATE_SUB(NOW(), INTERVAL 4 HOUR), DATE_SUB(NOW(), INTERVAL 3 HOUR), 'DELIVERED');

INSERT INTO Distribution_Records (distribution_id, organization_id, delivery_id, distribution_date, distribution_location, total_people, remarks) VALUES
(1, 1, 1, DATE_SUB(NOW(), INTERVAL 2 HOUR), 'Mirpur Community Center', 43, 'Bread distributed to 10 families');

INSERT INTO Distribution_Items (distribution_item_id, distribution_id, product_id, quantity_distributed) VALUES
(1, 1, 1, 20);

INSERT INTO Beneficiary_Allocations (distribution_item_id, beneficiary_id, quantity_received) VALUES
(1,1,2),(1,2,2),(1,3,2),(1,4,2),(1,5,2),(1,6,2),(1,7,2),(1,8,2),(1,9,2),(1,10,2);

INSERT INTO Inventory_Transactions (batch_id, transaction_type, quantity, reference_id) VALUES
(1,'PURCHASE',50,NULL),(2,'PURCHASE',20,NULL),(3,'PURCHASE',100,NULL),(4,'PURCHASE',40,NULL),
(5,'PURCHASE',30,NULL),(6,'PURCHASE',25,NULL),(7,'PURCHASE',60,NULL),(8,'PURCHASE',15,NULL),
(9,'PURCHASE',20,NULL),(10,'PURCHASE',80,NULL),
(1,'RESERVATION',20,1),
(1,'RESCUE',20,1),
(5,'RESERVATION',15,2),
(9,'WASTE',5,NULL);

INSERT INTO Notifications (user_id, message, notification_type) VALUES
(2, 'Your business account was approved.', 'VERIFICATION'),
(3, 'Your business account was approved.', 'VERIFICATION'),
(4, 'Your organization was approved.',     'VERIFICATION'),
(5, 'Your organization was approved.',     'VERIFICATION');

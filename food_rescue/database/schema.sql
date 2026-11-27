CREATE DATABASE IF NOT EXISTS smart_food_rescue_db CHARACTER SET utf8mb4;
USE smart_food_rescue_db;

CREATE TABLE Users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  phone VARCHAR(20) NULL,
  role ENUM('ADMIN','BUSINESS','ORG','VOLUNTEER') NOT NULL,
  account_status ENUM('ACTIVE','PENDING','BLOCKED') NOT NULL DEFAULT 'PENDING',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE Businesses (
  business_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  business_name VARCHAR(150) NOT NULL,
  business_type ENUM('RESTAURANT','BAKERY','SUPERSHOP','GROCERY','OTHER') NOT NULL,
  address TEXT NOT NULL,
  license_number VARCHAR(100) NULL,
  verification_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Organizations (
  organization_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  organization_name VARCHAR(150) NOT NULL,
  organization_type ENUM('NGO','VOLUNTEER_ORG') NOT NULL,
  registration_number VARCHAR(100) NULL,
  address TEXT NOT NULL,
  contact_number VARCHAR(20) NOT NULL,
  verification_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Organization_Members (
  membership_id INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NOT NULL,
  user_id INT NOT NULL,
  member_role ENUM('MANAGER','VOLUNTEER','STAFF') NOT NULL,
  joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  UNIQUE (organization_id, user_id),
  FOREIGN KEY (organization_id) REFERENCES Organizations(organization_id),
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Volunteers (
  volunteer_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  availability ENUM('AVAILABLE','BUSY','UNAVAILABLE') NOT NULL DEFAULT 'AVAILABLE',
  address TEXT NULL,
  emergency_contact VARCHAR(20) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Beneficiaries (
  beneficiary_id INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(20) NULL,
  address TEXT NOT NULL,
  family_size INT NOT NULL CHECK (family_size > 0),
  location VARCHAR(150) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (organization_id) REFERENCES Organizations(organization_id)
) ENGINE=InnoDB;

CREATE TABLE Food_Categories (
  category_id INT AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(100) NOT NULL UNIQUE,
  description TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE Food_Products (
  product_id INT AUTO_INCREMENT PRIMARY KEY,
  business_id INT NOT NULL,
  category_id INT NOT NULL,
  product_name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  unit VARCHAR(30) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (business_id) REFERENCES Businesses(business_id),
  FOREIGN KEY (category_id) REFERENCES Food_Categories(category_id)
) ENGINE=InnoDB;

CREATE TABLE Inventory_Batches (
  batch_id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  batch_number VARCHAR(100) NOT NULL,
  quantity DECIMAL(10,2) NOT NULL CHECK (quantity >= 0),
  purchase_price DECIMAL(10,2) NULL,
  selling_price DECIMAL(10,2) NOT NULL,
  manufactured_at DATE NULL,
  expiry_date DATE NULL,
  date_type ENUM('EXPIRY','BEST_BEFORE','SAFE_UNTIL') NOT NULL DEFAULT 'EXPIRY',
  storage_condition VARCHAR(150) NULL,
  batch_status ENUM('AVAILABLE','RESERVED','EXPIRED','DEPLETED')
    NOT NULL DEFAULT 'AVAILABLE',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (product_id, batch_number),
  FOREIGN KEY (product_id) REFERENCES Food_Products(product_id)
) ENGINE=InnoDB;

CREATE TABLE Production_Records (
  production_id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  production_date DATETIME NOT NULL,
  quantity_produced DECIMAL(10,2) NOT NULL CHECK (quantity_produced > 0),
  safe_until DATETIME NULL,
  storage_condition VARCHAR(150) NULL,
  FOREIGN KEY (product_id) REFERENCES Food_Products(product_id)
) ENGINE=InnoDB;

CREATE TABLE Sales_Records (
  sale_id INT AUTO_INCREMENT PRIMARY KEY,
  production_id INT NOT NULL,
  quantity_sold DECIMAL(10,2) NOT NULL CHECK (quantity_sold > 0),
  unit_price DECIMAL(10,2) NOT NULL,
  total_amount DECIMAL(12,2) NOT NULL,
  sale_date DATETIME NOT NULL,
  FOREIGN KEY (production_id) REFERENCES Production_Records(production_id)
) ENGINE=InnoDB;

CREATE TABLE Waste_Records (
  waste_id INT AUTO_INCREMENT PRIMARY KEY,
  batch_id INT NULL,
  production_id INT NULL,
  wasted_quantity DECIMAL(10,2) NOT NULL CHECK (wasted_quantity > 0),
  waste_reason VARCHAR(100) NOT NULL,
  waste_date DATETIME NOT NULL,
  remarks TEXT NULL,
  FOREIGN KEY (batch_id) REFERENCES Inventory_Batches(batch_id),
  FOREIGN KEY (production_id) REFERENCES Production_Records(production_id),
  CHECK ((batch_id IS NOT NULL AND production_id IS NULL)
      OR (batch_id IS NULL AND production_id IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE Food_Listings (
  listing_id INT AUTO_INCREMENT PRIMARY KEY,
  business_id INT NOT NULL,
  product_id INT NOT NULL,
  batch_id INT NULL,
  production_id INT NULL,
  listing_type ENUM('DONATION','DISCOUNTED_SALE') NOT NULL,
  quantity DECIMAL(10,2) NOT NULL CHECK (quantity > 0),
  original_price DECIMAL(10,2) NOT NULL,
  discounted_price DECIMAL(10,2) NOT NULL,
  listed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  safe_until DATETIME NOT NULL,
  listing_status ENUM('AVAILABLE','RESERVED','COMPLETED','EXPIRED','CANCELLED')
    NOT NULL DEFAULT 'AVAILABLE',
  FOREIGN KEY (business_id) REFERENCES Businesses(business_id),
  FOREIGN KEY (product_id) REFERENCES Food_Products(product_id),
  FOREIGN KEY (batch_id) REFERENCES Inventory_Batches(batch_id),
  FOREIGN KEY (production_id) REFERENCES Production_Records(production_id),
  CHECK ((batch_id IS NOT NULL AND production_id IS NULL)
      OR (batch_id IS NULL AND production_id IS NOT NULL)),
  CHECK ((listing_type = 'DONATION' AND discounted_price = 0)
      OR (listing_type = 'DISCOUNTED_SALE' AND discounted_price > 0
          AND discounted_price < original_price))
) ENGINE=InnoDB;

CREATE TABLE Food_Requests (
  request_id INT AUTO_INCREMENT PRIMARY KEY,
  listing_id INT NOT NULL,
  organization_id INT NOT NULL,
  requested_quantity DECIMAL(10,2) NOT NULL CHECK (requested_quantity > 0),
  request_date DATETIME DEFAULT CURRENT_TIMESTAMP,
  request_status ENUM('PENDING','APPROVED','REJECTED','CANCELLED','COMPLETED')
    NOT NULL DEFAULT 'PENDING',
  FOREIGN KEY (listing_id) REFERENCES Food_Listings(listing_id),
  FOREIGN KEY (organization_id) REFERENCES Organizations(organization_id)
) ENGINE=InnoDB;

CREATE TABLE Transactions (
  transaction_id INT AUTO_INCREMENT PRIMARY KEY,
  request_id INT NOT NULL UNIQUE,
  amount DECIMAL(12,2) NOT NULL,
  payment_method VARCHAR(50) NULL,
  payment_status ENUM('PENDING','PAID','FAILED','REFUNDED') NOT NULL DEFAULT 'PENDING',
  transaction_reference VARCHAR(150) NULL,
  payment_date DATETIME NULL,
  FOREIGN KEY (request_id) REFERENCES Food_Requests(request_id)
) ENGINE=InnoDB;

CREATE TABLE Deliveries (
  delivery_id INT AUTO_INCREMENT PRIMARY KEY,
  request_id INT NOT NULL,
  volunteer_id INT NOT NULL,
  delivery_quantity DECIMAL(10,2) NOT NULL CHECK (delivery_quantity > 0),
  pickup_location TEXT NOT NULL,
  delivery_location TEXT NOT NULL,
  assigned_at DATETIME NULL,
  pickup_time DATETIME NULL,
  delivery_time DATETIME NULL,
  delivery_status ENUM('PENDING','ASSIGNED','PICKED_UP','DELIVERED','FAILED','CANCELLED')
    NOT NULL DEFAULT 'PENDING',
  FOREIGN KEY (request_id) REFERENCES Food_Requests(request_id),
  FOREIGN KEY (volunteer_id) REFERENCES Volunteers(volunteer_id)
) ENGINE=InnoDB;

CREATE TABLE Distribution_Records (
  distribution_id INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NOT NULL,
  delivery_id INT NOT NULL,
  distribution_date DATETIME NOT NULL,
  distribution_location TEXT NOT NULL,
  total_people INT NOT NULL CHECK (total_people >= 0),
  remarks TEXT NULL,
  FOREIGN KEY (organization_id) REFERENCES Organizations(organization_id),
  FOREIGN KEY (delivery_id) REFERENCES Deliveries(delivery_id)
) ENGINE=InnoDB;

CREATE TABLE Distribution_Items (
  distribution_item_id INT AUTO_INCREMENT PRIMARY KEY,
  distribution_id INT NOT NULL,
  product_id INT NOT NULL,
  quantity_distributed DECIMAL(10,2) NOT NULL CHECK (quantity_distributed > 0),
  FOREIGN KEY (distribution_id) REFERENCES Distribution_Records(distribution_id),
  FOREIGN KEY (product_id) REFERENCES Food_Products(product_id)
) ENGINE=InnoDB;

CREATE TABLE Beneficiary_Allocations (
  allocation_id INT AUTO_INCREMENT PRIMARY KEY,
  distribution_item_id INT NOT NULL,
  beneficiary_id INT NOT NULL,
  quantity_received DECIMAL(10,2) NOT NULL CHECK (quantity_received > 0),
  received_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (distribution_item_id) REFERENCES Distribution_Items(distribution_item_id),
  FOREIGN KEY (beneficiary_id) REFERENCES Beneficiaries(beneficiary_id)
) ENGINE=InnoDB;

CREATE TABLE Notifications (
  notification_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message TEXT NOT NULL,
  notification_type VARCHAR(50) NOT NULL,
  is_read BOOLEAN DEFAULT FALSE,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Complaints (
  complaint_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  subject VARCHAR(150) NOT NULL,
  description TEXT NOT NULL,
  complaint_status ENUM('PENDING','IN_PROGRESS','RESOLVED','REJECTED')
    NOT NULL DEFAULT 'PENDING',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Listing_Status_History (
  history_id INT AUTO_INCREMENT PRIMARY KEY,
  listing_id INT NOT NULL,
  old_status VARCHAR(30) NULL,
  new_status VARCHAR(30) NOT NULL,
  changed_by INT NOT NULL,
  changed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (listing_id) REFERENCES Food_Listings(listing_id),
  FOREIGN KEY (changed_by) REFERENCES Users(user_id)
) ENGINE=InnoDB;

CREATE TABLE Inventory_Transactions (
  inventory_transaction_id INT AUTO_INCREMENT PRIMARY KEY,
  batch_id INT NOT NULL,
  transaction_type ENUM('PURCHASE','PRODUCTION','SALE','WASTE','RESERVATION',
                        'RELEASE','RESCUE') NOT NULL,
  quantity DECIMAL(10,2) NOT NULL,
  reference_id INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (batch_id) REFERENCES Inventory_Batches(batch_id)
) ENGINE=InnoDB;

CREATE TABLE Payments (
  payment_id INT AUTO_INCREMENT PRIMARY KEY,
  transaction_id INT NOT NULL,
  provider VARCHAR(50) NULL,
  provider_reference VARCHAR(150) NULL,
  payment_status VARCHAR(30) NOT NULL,
  paid_at DATETIME NULL,
  FOREIGN KEY (transaction_id) REFERENCES Transactions(transaction_id)
) ENGINE=InnoDB;

CREATE TABLE Product_Images (
  image_id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  image_url VARCHAR(255) NOT NULL,
  uploaded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES Food_Products(product_id)
) ENGINE=InnoDB;

CREATE TABLE Organization_Verifications (
  verification_id INT AUTO_INCREMENT PRIMARY KEY,
  organization_id INT NULL,
  business_id INT NULL,
  document_type VARCHAR(100) NOT NULL,
  document_path VARCHAR(255) NOT NULL,
  verification_status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  verified_by INT NULL,
  verified_at DATETIME NULL,
  FOREIGN KEY (organization_id) REFERENCES Organizations(organization_id),
  FOREIGN KEY (business_id) REFERENCES Businesses(business_id),
  FOREIGN KEY (verified_by) REFERENCES Users(user_id),
  CHECK ((organization_id IS NOT NULL AND business_id IS NULL)
      OR (organization_id IS NULL AND business_id IS NOT NULL))
) ENGINE=InnoDB;

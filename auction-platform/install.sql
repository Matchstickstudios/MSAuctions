-- Matchstick Auctions - player auction platform schema (MySQL 5.7+ / MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tournaments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  public_key CHAR(16) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  sport VARCHAR(30) NOT NULL DEFAULT 'cricket',
  venue VARCHAR(150) NULL,
  auction_date DATE NULL,
  logo VARCHAR(255) NULL,
  purse BIGINT UNSIGNED NOT NULL DEFAULT 10000000,
  base_price BIGINT UNSIGNED NOT NULL DEFAULT 100000,
  min_squad SMALLINT UNSIGNED NOT NULL DEFAULT 11,
  max_squad SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  increments TEXT NULL,
  status ENUM('setup','live','finished') NOT NULL DEFAULT 'setup',
  mobile_bidding TINYINT(1) NOT NULL DEFAULT 0,
  reg_open TINYINT(1) NOT NULL DEFAULT 0,
  reg_fee INT UNSIGNED NOT NULL DEFAULT 0,
  reg_upi VARCHAR(100) NULL,
  current_player_id INT UNSIGNED NULL,
  current_bid BIGINT UNSIGNED NOT NULL DEFAULT 0,
  current_team_id INT UNSIGNED NULL,
  bid_status ENUM('idle','bidding','sold','unsold') NOT NULL DEFAULT 'idle',
  state_version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (user_id),
  CONSTRAINT fk_t_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS teams (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  short_name VARCHAR(10) NOT NULL,
  owner_name VARCHAR(100) NULL,
  owner_phone VARCHAR(20) NULL,
  color VARCHAR(7) NOT NULL DEFAULT '#f5b301',
  logo VARCHAR(255) NULL,
  pin CHAR(6) NOT NULL,
  pin_fails TINYINT UNSIGNED NOT NULL DEFAULT 0,
  pin_locked_until DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tournament_id),
  CONSTRAINT fk_team_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  base_price BIGINT UNSIGNED NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  KEY (tournament_id),
  CONSTRAINT fk_cat_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS players (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(40) NULL,
  extra TEXT NULL,               -- JSON of sport-specific fields (batting style, bowling style, ...)
  age TINYINT UNSIGNED NULL,
  city VARCHAR(100) NULL,
  phone VARCHAR(20) NULL,
  photo VARCHAR(255) NULL,
  base_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  order_no INT NOT NULL DEFAULT 0,
  status ENUM('pending','available','sold','unsold','archived') NOT NULL DEFAULT 'available',
  archived_from VARCHAR(12) NULL,   -- status before archiving, given back by Bring back
  is_icon TINYINT(1) NOT NULL DEFAULT 0, -- with the team before the auction, never auctioned
  team_id INT UNSIGNED NULL,
  sold_price BIGINT UNSIGNED NULL,
  sold_at DATETIME NULL,
  source ENUM('admin','self') NOT NULL DEFAULT 'admin',
  payment_ref VARCHAR(100) NULL,
  pay_status ENUM('none','unpaid','submitted','verified','rejected') NOT NULL DEFAULT 'none',
  reg_token CHAR(32) NULL UNIQUE,   -- private link a player uses to come back and pay
  fee_due INT UNSIGNED NOT NULL DEFAULT 0,
  fee_qr_id VARCHAR(40) NULL,       -- Razorpay QR code shown to this player
  pay_tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  pay_last_try DATETIME NULL,
  pay_proof VARCHAR(255) NULL,      -- payment screenshot
  pay_note VARCHAR(200) NULL,       -- why the organiser did not approve the payment
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tournament_id, status),
  KEY (team_id),
  CONSTRAINT fk_p_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_p_cat FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_p_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bids (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tournament_id INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NOT NULL,
  team_id INT UNSIGNED NOT NULL,
  amount BIGINT UNSIGNED NOT NULL,
  source ENUM('admin','mobile') NOT NULL DEFAULT 'admin',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tournament_id, player_id),
  CONSTRAINT fk_b_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_b_p FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
  CONSTRAINT fk_b_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fee_qrs (
  id VARCHAR(40) PRIMARY KEY,       -- Razorpay QR code ID
  tournament_id INT UNSIGNED NOT NULL,
  amount INT UNSIGNED NOT NULL,     -- rupees
  key_id VARCHAR(60) NOT NULL,      -- test and live keys need separate QR codes
  image_url VARCHAR(500) NOT NULL,
  upi_link VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tournament_id),
  CONSTRAINT fk_q_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
  provider_id VARCHAR(60) PRIMARY KEY, -- one payment can register one player only
  tournament_id INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NULL,
  utr VARCHAR(40) NULL,
  amount INT UNSIGNED NOT NULL,     -- rupees
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (tournament_id),
  CONSTRAINT fk_pay_t FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_p FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

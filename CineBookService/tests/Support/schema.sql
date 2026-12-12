

-- 1. MODULE DANH MỤC & ĐỊA ĐIỂM (MASTER DATA)
CREATE TABLE cities (
    cityid SERIAL PRIMARY KEY,
    cityname VARCHAR(100) NOT NULL,
    isactive BOOLEAN DEFAULT TRUE
);

CREATE TABLE theaters (
    theaterid SERIAL PRIMARY KEY,
    cityid INT REFERENCES cities(cityid),
    theatername VARCHAR(150) NOT NULL,
    address TEXT NOT NULL,
    totalscreens INT DEFAULT 0,
    isactive BOOLEAN DEFAULT TRUE
);

CREATE TABLE screens (
    screenid SERIAL PRIMARY KEY,
    theaterid INT REFERENCES theaters(theaterid) ON DELETE CASCADE,
    screenname VARCHAR(50) NOT NULL,
    totalseats INT NOT NULL
);

CREATE TABLE seatcategories (
    categoryid SERIAL PRIMARY KEY,
    categoryname VARCHAR(50) NOT NULL,
    basepricemultiplier NUMERIC(3,2) DEFAULT 1.0,
    fixedprice NUMERIC(12,2) NOT NULL CHECK (fixedprice > 0)
);

CREATE TABLE seats (
    seatid SERIAL PRIMARY KEY,
    screenid INT REFERENCES screens(screenid) ON DELETE CASCADE,
    categoryid INT REFERENCES seatcategories(categoryid),
    rowname VARCHAR(5) NOT NULL,
    seatnumber INT NOT NULL
);

-- 2. MODULE PHIM & SUẤT CHIẾU (MOVIES & SHOWTIMES)
CREATE TABLE genres (
    genreid SERIAL PRIMARY KEY,
    genrename VARCHAR(100) NOT NULL,
    description TEXT
);

CREATE TABLE movies (
    movieid SERIAL PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    synopsis TEXT,
    durationminutes INT NOT NULL,
    releasedate DATE NOT NULL,
    language VARCHAR(50) NOT NULL,
    director VARCHAR(150),
    castcrew TEXT,
    posterurl TEXT,
    trailerurl TEXT,
    rating NUMERIC(3,1) DEFAULT 0.0,
    status INT DEFAULT 1
);

CREATE TABLE moviegenres (
    movieid INT REFERENCES movies(movieid) ON DELETE CASCADE,
    genreid INT REFERENCES genres(genreid) ON DELETE CASCADE,
    PRIMARY KEY (movieid, genreid)
);

CREATE TABLE showtimes (
    showtimeid SERIAL PRIMARY KEY,
    movieid INT REFERENCES movies(movieid),
    screenid INT REFERENCES screens(screenid),
    starttime TIMESTAMP NOT NULL,
    endtime TIMESTAMP NOT NULL,
    ticketprice NUMERIC(18,2) NOT NULL
);

-- 3. MODULE NGƯỜI DÙNG & PHÂN QUYỀN (RBAC)
CREATE TABLE roles (
    roleid SERIAL PRIMARY KEY,
    rolename VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(150)
);

CREATE TABLE permissions (
    permissionid SERIAL PRIMARY KEY,
    permissionkey VARCHAR(100) NOT NULL UNIQUE,
    permissionname VARCHAR(150) NOT NULL,
    modulename VARCHAR(50) NOT NULL
);

CREATE TABLE rolepermissions (
    roleid INT REFERENCES roles(roleid) ON DELETE CASCADE,
    permissionid INT REFERENCES permissions(permissionid) ON DELETE CASCADE,
    PRIMARY KEY (roleid, permissionid)
);

CREATE TABLE users (
    userid SERIAL PRIMARY KEY,
    roleid INT REFERENCES roles(roleid),
    preferredcityid INT REFERENCES cities(cityid),
    fullname VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phonenumber VARCHAR(20) UNIQUE,
    passwordhash VARCHAR(255) NOT NULL,
    age INT,
    preferredlanguage VARCHAR(50) DEFAULT 'Vietnamese',
    createdat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    isactive BOOLEAN DEFAULT TRUE
);

-- 4. MODULE GIAO DỊCH, ĐẶT VÉ & ĐÁNH GIÁ
CREATE TABLE bookings (
    bookingid SERIAL PRIMARY KEY,
    bookingcode VARCHAR(50) UNIQUE NOT NULL,
    userid INT REFERENCES users(userid),
    showtimeid INT REFERENCES showtimes(showtimeid),
    totalamount NUMERIC(18,2) NOT NULL,
    paymentstatus VARCHAR(30) DEFAULT 'Pending',
    createdat TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE bookingdetails (
    detailid SERIAL PRIMARY KEY,
    bookingid INT REFERENCES bookings(bookingid) ON DELETE CASCADE,
    seatid INT REFERENCES seats(seatid),
    price NUMERIC(18,2) NOT NULL
);

CREATE TABLE reviews (
    reviewid SERIAL PRIMARY KEY,
    movieid INT REFERENCES movies(movieid) ON DELETE CASCADE,
    userid INT REFERENCES users(userid) ON DELETE CASCADE,
    rating INT CHECK (rating BETWEEN 1 AND 5) NOT NULL,
    comment TEXT,
    createdat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    isapproved BOOLEAN DEFAULT TRUE
);

-- 5. MODULE ĐỒ ĂN & THỨC UỐNG (F&B)
CREATE TABLE fooditems (
    foodid SERIAL PRIMARY KEY,
    itemname VARCHAR(150) NOT NULL,
    category VARCHAR(50) NOT NULL,
    price NUMERIC(18,2) NOT NULL,
    imageurl TEXT,
    isactive BOOLEAN DEFAULT TRUE
);

CREATE TABLE combos (
    comboid SERIAL PRIMARY KEY,
    comboname VARCHAR(150) NOT NULL,
    price NUMERIC(18,2) NOT NULL,
    imageurl TEXT,
    isactive BOOLEAN DEFAULT TRUE
);

CREATE TABLE comboitems (
    comboid INT REFERENCES combos(comboid) ON DELETE CASCADE,
    foodid INT REFERENCES fooditems(foodid) ON DELETE CASCADE,
    quantity INT NOT NULL DEFAULT 1,
    PRIMARY KEY (comboid, foodid)
);

CREATE TABLE bookingfnb (
    detailid SERIAL PRIMARY KEY,
    bookingid INT REFERENCES bookings(bookingid) ON DELETE CASCADE,
    foodid INT REFERENCES fooditems(foodid) NULL,
    comboid INT REFERENCES combos(comboid) NULL,
    quantity INT NOT NULL,
    unitprice NUMERIC(18,2) NOT NULL
);

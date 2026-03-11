-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Feb 23, 2026 at 12:21 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `void_inventory`
--

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `size` varchar(50) DEFAULT NULL,
  `stock` int(11) NOT NULL,
  `image` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `size`, `stock`, `image`) VALUES
(6, 'Philemon', 'Small', 13, NULL),
(7, 'Philemon', 'Medium', 34, NULL),
(8, 'Philemon', 'Large', 26, NULL),
(9, 'Philemon', 'Extra Large', 9, NULL),
(10, 'NoSignal', 'Small', 18, NULL),
(11, 'NoSignal', 'Medium', 3, NULL),
(12, 'NoSignal', 'Large', 6, NULL),
(13, 'NoSignal', 'Extra Large', 14, NULL),
(14, 'Bubbles', 'Small', 23, NULL),
(15, 'Bubbles', 'Medium', 20, NULL),
(16, 'Bubbles', 'Large', 15, NULL),
(17, 'Bubbles', 'Extra Large', 27, NULL),
(18, 'Alice', 'Small', 17, NULL),
(19, 'Alice', 'Medium', 9, NULL),
(20, 'Alice', 'Large', 2, NULL),
(21, 'Alice', 'Extra Large', 12, NULL),
(22, 'Evoker', 'Small', 24, NULL),
(23, 'Evoker', 'Medium', 14, NULL),
(24, 'Evoker', 'Large', 2, NULL),
(25, 'Evoker', 'Extra Large', 8, NULL),
(26, 'GhostMode', 'Small', 5, NULL),
(27, 'GhostMode', 'Medium', 1, NULL),
(28, 'GhostMode', 'Large', 1, NULL),
(29, 'GhostMode', 'Extra Large', 13, NULL),
(30, 'Time', 'Small', 12, NULL),
(31, 'Time', 'Medium', 17, NULL),
(32, 'Time', 'Large', 9, NULL),
(33, 'Time', 'Extra Large', 12, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

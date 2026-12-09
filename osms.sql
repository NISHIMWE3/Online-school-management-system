-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 12:26 PM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.0.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `osms`
--

-- --------------------------------------------------------

--
-- Table structure for table `classes`
--

CREATE TABLE `classes` (
  `id` int(10) UNSIGNED NOT NULL,
  `teacher_id` int(10) UNSIGNED NOT NULL,
  `class_name` varchar(120) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `classes`
--

INSERT INTO `classes` (`id`, `teacher_id`, `class_name`, `created_at`) VALUES
(1, 2, 'S5MCE', '2026-12-09 09:20:05'),
(2, 2, 'S4 MCE', '2026-12-09 09:20:48');

-- --------------------------------------------------------

--
-- Table structure for table `class_subjects`
--

CREATE TABLE `class_subjects` (
  `id` int(10) UNSIGNED NOT NULL,
  `class_id` int(10) UNSIGNED NOT NULL,
  `subject_name` varchar(120) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class_subjects`
--

INSERT INTO `class_subjects` (`id`, `class_id`, `subject_name`, `created_at`) VALUES
(1, 2, 'MATHEMATICS', '2026-12-09 09:31:00'),
(2, 2, 'COMPUTER', '2026-12-09 09:31:15'),
(3, 2, 'ECONOMICS', '2026-12-09 09:31:25'),
(4, 2, 'ENGLISH', '2026-12-09 09:31:33'),
(5, 2, 'KINYARWANDA', '2026-12-09 09:31:54');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(10) UNSIGNED NOT NULL,
  `class_id` int(10) UNSIGNED NOT NULL,
  `student_number` int(10) UNSIGNED DEFAULT NULL,
  `student_code` varchar(140) DEFAULT NULL,
  `first_name` varchar(80) NOT NULL,
  `last_name` varchar(80) NOT NULL,
  `email` varchar(190) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `class_id`, `student_number`, `student_code`, `first_name`, `last_name`, `email`, `created_at`) VALUES
(1, 2, 1, 'S4MCE001', 'ABIMANA', 'GRACE', NULL, '2026-12-09 09:28:01'),
(2, 2, 2, 'S4MCE002', 'ISHIMWE', 'MARTINE', NULL, '2026-12-09 09:29:16'),
(3, 2, 3, 'S4MCE003', 'MUGWANEZA', 'ANGE', NULL, '2026-12-09 09:29:33'),
(4, 2, 4, 'S4MCE004', 'KWITONDA', 'BOSS', NULL, '2026-12-09 09:30:00'),
(5, 2, 5, 'S4MCE005', 'UMUHIRE', 'DIVINE', NULL, '2026-12-09 09:30:16');

-- --------------------------------------------------------

--
-- Table structure for table `student_conduct`
--

CREATE TABLE `student_conduct` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `conduct_marks` decimal(5,2) DEFAULT NULL,
  `mistake` text DEFAULT NULL,
  `updated_by` int(10) UNSIGNED NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student_conduct`
--

INSERT INTO `student_conduct` (`id`, `student_id`, `conduct_marks`, `mistake`, `updated_by`, `updated_at`) VALUES
(1, 1, 95.00, 'Excellent displine and respect', 3, '2026-12-09 09:46:34'),
(2, 2, 90.00, 'Respectful and obedient', 3, '2026-12-09 09:47:34'),
(3, 4, 80.00, 'Talks frequently during lessons', 3, '2026-12-09 09:48:23'),
(4, 3, 70.00, 'Does not complete assignment regularly', 3, '2026-12-09 09:49:10'),
(5, 5, 60.00, 'Does not follow school rules consistently', 3, '2026-12-09 09:50:00');

-- --------------------------------------------------------

--
-- Table structure for table `subject_marks`
--

CREATE TABLE `subject_marks` (
  `id` int(10) UNSIGNED NOT NULL,
  `student_id` int(10) UNSIGNED NOT NULL,
  `subject_id` int(10) UNSIGNED NOT NULL,
  `marks` decimal(5,2) NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `subject_marks`
--

INSERT INTO `subject_marks` (`id`, `student_id`, `subject_id`, `marks`, `updated_at`) VALUES
(1, 1, 2, 40.00, '2026-12-09 09:32:57'),
(2, 2, 2, 55.00, '2026-12-09 09:33:19'),
(4, 4, 2, 45.00, '2026-12-09 09:33:30'),
(5, 3, 2, 60.00, '2026-12-09 09:33:46'),
(6, 5, 2, 40.00, '2026-12-09 09:34:02'),
(7, 3, 3, 80.00, '2026-12-09 09:34:12'),
(8, 2, 3, 88.00, '2026-12-09 09:34:17'),
(9, 4, 3, 90.00, '2026-12-09 09:34:22'),
(10, 1, 3, 75.00, '2026-12-09 09:34:27'),
(11, 5, 3, 88.00, '2026-12-09 09:34:40'),
(12, 2, 4, 90.00, '2026-12-09 09:34:49'),
(13, 3, 4, 90.00, '2026-12-09 09:34:53'),
(14, 4, 4, 92.00, '2026-12-09 09:35:02'),
(15, 5, 4, 85.00, '2026-12-09 09:35:08'),
(16, 1, 4, 93.00, '2026-12-09 09:35:22'),
(17, 2, 5, 78.00, '2026-12-09 09:35:42'),
(18, 3, 5, 93.00, '2026-12-09 09:35:49'),
(19, 4, 5, 85.00, '2026-12-09 09:35:56'),
(20, 5, 5, 90.00, '2026-12-09 09:36:11'),
(21, 1, 5, 90.00, '2026-12-09 09:36:19'),
(22, 3, 1, 70.00, '2026-12-09 09:36:27'),
(23, 4, 1, 72.00, '2026-12-09 09:36:41'),
(24, 2, 1, 70.00, '2026-12-09 09:36:49'),
(25, 5, 1, 71.00, '2026-12-09 09:36:58'),
(26, 1, 1, 85.00, '2026-12-09 09:37:08');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(80) NOT NULL,
  `last_name` varchar(80) NOT NULL,
  `email` varchar(190) NOT NULL,
  `role` enum('teacher','dos','admin') NOT NULL,
  `password` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `last_name`, `email`, `role`, `password`, `status`, `created_at`) VALUES
(1, 'NISHIMWE', 'Ernestine', 'nishimweernestine2002@gmail.com', 'admin', '$2y$10$GO6Lfk4HJHgYxgjx.TIPLOdGE1hJdSEkf39nJqHBdZ05XBfROHXTS', 'approved', '2026-12-09 09:06:44'),
(2, 'MUGWANEZA', 'Angelique', 'nishimweernestine02@gmail.com', 'teacher', '$2y$10$72xOnSBeZ9TPbSygs/R5ZuPVjvUpYeaAACNunhq3HBVGrzm5FExDS', 'approved', '2026-12-09 09:16:08'),
(3, 'NISHIMWE', 'RENE', 'biziyaremyealphonse@gmail.com', 'dos', '$2y$10$DqRsxpjGgwMRJFBNUrdn8eivdjfRwM3L1YEYr.4uxErTaFej0HqV2', 'approved', '2026-12-09 09:40:11');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `classes`
--
ALTER TABLE `classes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_teacher_class` (`teacher_id`,`class_name`);

--
-- Indexes for table `class_subjects`
--
ALTER TABLE `class_subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class_subject` (`class_id`,`subject_name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_class_student_number` (`class_id`,`student_number`);

--
-- Indexes for table `student_conduct`
--
ALTER TABLE `student_conduct`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_conduct` (`student_id`),
  ADD KEY `conduct_dos_fk` (`updated_by`);

--
-- Indexes for table `subject_marks`
--
ALTER TABLE `subject_marks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_student_subject` (`student_id`,`subject_id`),
  ADD KEY `subject_marks_subject_fk` (`subject_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `classes`
--
ALTER TABLE `classes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `class_subjects`
--
ALTER TABLE `class_subjects`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `student_conduct`
--
ALTER TABLE `student_conduct`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `subject_marks`
--
ALTER TABLE `subject_marks`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `classes`
--
ALTER TABLE `classes`
  ADD CONSTRAINT `classes_teacher_fk` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `class_subjects`
--
ALTER TABLE `class_subjects`
  ADD CONSTRAINT `subjects_class_fk` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_class_fk` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_conduct`
--
ALTER TABLE `student_conduct`
  ADD CONSTRAINT `conduct_dos_fk` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `conduct_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `subject_marks`
--
ALTER TABLE `subject_marks`
  ADD CONSTRAINT `subject_marks_student_fk` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `subject_marks_subject_fk` FOREIGN KEY (`subject_id`) REFERENCES `class_subjects` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- MySQL dump 10.13  Distrib 8.4.3, for Win64 (x86_64)
--
-- Host: localhost    Database: sjseguridad
-- ------------------------------------------------------
-- Server version	8.4.3

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Dumping data for table `servicio_cliente_casos`
--

LOCK TABLES `servicio_cliente_casos` WRITE;
/*!40000 ALTER TABLE `servicio_cliente_casos` DISABLE KEYS */;
INSERT INTO `servicio_cliente_casos` (`id`, `consecutivo`, `fecha_recepcion`, `fecha_ejecucion`, `fecha_verificacion`, `fecha_plazo_respuesta`, `tipo_cliente`, `tipologia_id`, `fuente_id`, `commercial_client_id`, `cliente_nombre`, `city_id`, `descripcion`, `categoria_id`, `correccion`, `accion_realizar`, `responsable_id`, `dias_habiles`, `proceso_id`, `eficacia`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES (1,1,'2026-11-06','2026-11-06',NULL,'2026-11-20','externo',2,3,140,'INGEMA SA',1,'EJEMPLO',1,'EJEMPLO','EJEMPLO',1,NULL,NULL,'en_proceso',28,28,'2026-11-06 20:40:35','2026-11-06 21:38:48'),(2,2,'2026-11-06','2026-11-06',NULL,'2026-11-20','externo',2,4,122,'BRILLASEO S.A.S.',559,'ADFASFASDFAS',1,'SDFASDFASDF','SDFASDFSAFDAS',2,NULL,NULL,'abierto',28,28,'2026-11-06 21:34:25','2026-11-06 21:34:25');
/*!40000 ALTER TABLE `servicio_cliente_casos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `servicio_cliente_caso_observaciones`
--

LOCK TABLES `servicio_cliente_caso_observaciones` WRITE;
/*!40000 ALTER TABLE `servicio_cliente_caso_observaciones` DISABLE KEYS */;
INSERT INTO `servicio_cliente_caso_observaciones` (`id`, `caso_id`, `texto`, `created_by`, `created_at`, `updated_at`) VALUES (1,1,'OBSERVACION 2',28,'2026-11-06 20:42:40','2026-11-06 20:42:40'),(3,2,'EJEMPLO DE OBCERCACION 1',28,'2026-11-06 21:35:07','2026-11-06 21:35:07'),(4,2,'EJEMPLO DE OBCERCACION 2',28,'2026-11-06 21:35:07','2026-11-06 21:35:22');
/*!40000 ALTER TABLE `servicio_cliente_caso_observaciones` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping data for table `servicio_cliente_caso_adjuntos`
--

LOCK TABLES `servicio_cliente_caso_adjuntos` WRITE;
/*!40000 ALTER TABLE `servicio_cliente_caso_adjuntos` DISABLE KEYS */;
/*!40000 ALTER TABLE `servicio_cliente_caso_adjuntos` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-11 11:49:20

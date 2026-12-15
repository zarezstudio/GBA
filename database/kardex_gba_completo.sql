-- MySQL dump 10.13  Distrib 8.0.46, for macos15 (arm64)
--
-- Host: 208.109.50.216    Database: kardex_gba
-- ------------------------------------------------------
-- Server version	5.5.5-10.11.19-MariaDB-cll-lve

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

DROP TABLE IF EXISTS `resultados_produccion`;

--
-- Table structure for table `almacenes`
--

DROP TABLE IF EXISTS `almacenes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `almacenes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `descripcion` varchar(220) NOT NULL DEFAULT '',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`),
  CONSTRAINT `chk_almacen_nombre` CHECK (char_length(trim(`nombre`)) > 0)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `almacenes`
--

LOCK TABLES `almacenes` WRITE;
/*!40000 ALTER TABLE `almacenes` DISABLE KEYS */;
INSERT INTO `almacenes` VALUES (1,'Fresa fresca','Fruta recibida de productores, sin procesar',1),(2,'Semi PT','Producto semiterminado que puede volver a proceso',1),(3,'Congelado interno','Producto terminado congelado en planta (SQF)',1),(4,'Congelado externo','Producto terminado en bodegas externas',1);
/*!40000 ALTER TABLE `almacenes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autenticacion_intentos`
--

DROP TABLE IF EXISTS `autenticacion_intentos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `autenticacion_intentos` (
  `clave` char(64) NOT NULL,
  `fallos` smallint(5) unsigned NOT NULL DEFAULT 0,
  `inicio_ventana` datetime NOT NULL,
  `bloqueado_hasta` datetime DEFAULT NULL,
  `actualizada_en` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`clave`),
  KEY `idx_autenticacion_actualizada` (`actualizada_en`),
  CONSTRAINT `chk_autenticacion_fallos` CHECK (`fallos` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autenticacion_intentos`
--

LOCK TABLES `autenticacion_intentos` WRITE;
/*!40000 ALTER TABLE `autenticacion_intentos` DISABLE KEYS */;
INSERT INTO `autenticacion_intentos` VALUES ('02bda1cc5781fa4edb35fcaf44d3eeb5dfc84d6cdab430ca54fc65d8e7a498c6',0,'2026-12-12 15:30:25',NULL,'2026-12-12 21:30:25'),('a06102b548670535d1405b543f28fd7a8a3def13c742f95e1bd1747b624ba386',0,'2026-12-12 15:30:25',NULL,'2026-12-12 21:30:25');
/*!40000 ALTER TABLE `autenticacion_intentos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `existencias`
--

DROP TABLE IF EXISTS `existencias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `existencias` (
  `tarima` varchar(40) NOT NULL,
  `producto_clave` varchar(32) NOT NULL,
  `almacen_id` bigint(20) unsigned NOT NULL,
  `cantidad` decimal(14,3) NOT NULL DEFAULT 0.000,
  PRIMARY KEY (`tarima`,`producto_clave`,`almacen_id`),
  UNIQUE KEY `uq_existencias_tarima` (`tarima`),
  KEY `fk_existencia_producto` (`producto_clave`),
  KEY `fk_existencia_almacen` (`almacen_id`),
  CONSTRAINT `fk_existencia_almacen` FOREIGN KEY (`almacen_id`) REFERENCES `almacenes` (`id`),
  CONSTRAINT `fk_existencia_producto` FOREIGN KEY (`producto_clave`) REFERENCES `productos` (`clave`),
  CONSTRAINT `chk_existencia_no_negativa` CHECK (`cantidad` >= 0),
  CONSTRAINT `chk_existencia_tarima` CHECK (char_length(trim(`tarima`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `existencias`
--

LOCK TABLES `existencias` WRITE;
/*!40000 ALTER TABLE `existencias` DISABLE KEYS */;
INSERT INTO `existencias` VALUES ('T-090','FREN',3,20.000),('T-102','FC12N',4,24.000),('T-103','FRESCA',1,0.000),('T-104','FRESCA',1,0.000),('T-105','FDES',2,2500.000);
/*!40000 ALTER TABLE `existencias` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `lineas_automatizacion`
--

DROP TABLE IF EXISTS `lineas_automatizacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `lineas_automatizacion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` bigint(20) unsigned NOT NULL,
  `flujo_id` varchar(40) NOT NULL,
  `estado` enum('En proceso','En pausa','Completada') NOT NULL DEFAULT 'En proceso',
  `paso_actual` smallint(5) unsigned NOT NULL DEFAULT 0,
  `tarima_actual` varchar(40) NOT NULL DEFAULT '',
  `producto_actual` varchar(32) NOT NULL DEFAULT '',
  `proceso_produccion_id` bigint(20) unsigned DEFAULT NULL,
  `ejecuciones_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`ejecuciones_json`)),
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_linea_automatizacion_proceso` (`proceso_produccion_id`),
  KEY `idx_linea_automatizacion_usuario_estado` (`usuario_id`,`estado`,`fecha_actualizacion`),
  CONSTRAINT `fk_linea_automatizacion_proceso` FOREIGN KEY (`proceso_produccion_id`) REFERENCES `procesos_produccion` (`id`),
  CONSTRAINT `fk_linea_automatizacion_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `chk_linea_automatizacion_paso` CHECK (`paso_actual` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `lineas_automatizacion`
--

LOCK TABLES `lineas_automatizacion` WRITE;
/*!40000 ALTER TABLE `lineas_automatizacion` DISABLE KEYS */;
INSERT INTO `lineas_automatizacion` VALUES (1,1,'recepcion_produccion','Completada',3,'T-105','FDES',NULL,'[{\"tipo\":\"recepcion\",\"tarima\":\"T-103\",\"producto\":\"FRESCA\",\"camino\":\"\",\"movimiento_id\":12},{\"tipo\":\"salida_produccion\",\"tarima\":\"T-103\",\"producto\":\"FRESCA\",\"camino\":\"\",\"movimiento_id\":14},{\"tipo\":\"entrada_produccion\",\"tarima\":\"T-105\",\"producto\":\"FDES\",\"camino\":\"Camino A\",\"movimiento_id\":15}]','2026-12-10 16:32:17','2026-12-10 16:33:43'),(2,1,'recepcion_produccion','En pausa',2,'T-104','FRESCA',4,'[{\"tipo\":\"recepcion\",\"tarima\":\"T-104\",\"producto\":\"FRESCA\",\"camino\":\"\",\"movimiento_id\":13},{\"tipo\":\"salida_produccion\",\"tarima\":\"T-104\",\"producto\":\"FRESCA\",\"camino\":\"\",\"movimiento_id\":16}]','2026-12-10 16:32:55','2026-12-10 16:35:03');
/*!40000 ALTER TABLE `lineas_automatizacion` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `movimientos`
--

DROP TABLE IF EXISTS `movimientos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `movimientos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `clave_idempotencia` varchar(100) NOT NULL,
  `tarima` varchar(40) NOT NULL,
  `producto_clave` varchar(32) NOT NULL,
  `tipo_movimiento` enum('recepcion','maquila_iqf','salida_produccion','entrada_produccion','traspaso','embarque','detector_metales','ajuste_entrada','ajuste_salida') NOT NULL,
  `cantidad` decimal(14,3) NOT NULL,
  `unidad` varchar(32) NOT NULL,
  `almacen_origen_id` bigint(20) unsigned DEFAULT NULL,
  `almacen_destino_id` bigint(20) unsigned DEFAULT NULL,
  `referencia` varchar(120) NOT NULL DEFAULT '',
  `po_folio` varchar(40) DEFAULT NULL,
  `motivo` varchar(500) NOT NULL DEFAULT '',
  `fecha_movimiento` datetime NOT NULL,
  `fecha_captura` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_proceso` datetime DEFAULT NULL,
  `saldo_origen_antes` decimal(14,3) DEFAULT NULL,
  `saldo_origen_despues` decimal(14,3) DEFAULT NULL,
  `saldo_destino_antes` decimal(14,3) DEFAULT NULL,
  `saldo_destino_despues` decimal(14,3) DEFAULT NULL,
  `usuario_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clave_idempotencia` (`clave_idempotencia`),
  KEY `fk_movimiento_origen` (`almacen_origen_id`),
  KEY `fk_movimiento_destino` (`almacen_destino_id`),
  KEY `fk_movimiento_usuario` (`usuario_id`),
  KEY `idx_movimiento_tarima_fecha` (`tarima`,`fecha_movimiento`,`id`),
  KEY `idx_movimiento_producto_fecha` (`producto_clave`,`fecha_movimiento`,`id`),
  KEY `idx_movimiento_orden` (`po_folio`,`tipo_movimiento`),
  CONSTRAINT `fk_movimiento_destino` FOREIGN KEY (`almacen_destino_id`) REFERENCES `almacenes` (`id`),
  CONSTRAINT `fk_movimiento_orden` FOREIGN KEY (`po_folio`) REFERENCES `ordenes_compra` (`clave`),
  CONSTRAINT `fk_movimiento_origen` FOREIGN KEY (`almacen_origen_id`) REFERENCES `almacenes` (`id`),
  CONSTRAINT `fk_movimiento_producto` FOREIGN KEY (`producto_clave`) REFERENCES `productos` (`clave`),
  CONSTRAINT `fk_movimiento_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `chk_movimiento_cantidad` CHECK (`cantidad` > 0),
  CONSTRAINT `chk_movimiento_idempotencia` CHECK (char_length(trim(`clave_idempotencia`)) > 0),
  CONSTRAINT `chk_movimiento_tarima` CHECK (char_length(trim(`tarima`)) > 0),
  CONSTRAINT `chk_movimiento_rutas` CHECK (`tipo_movimiento` in ('recepcion','maquila_iqf','entrada_produccion','ajuste_entrada') and `almacen_origen_id` is null and `almacen_destino_id` is not null or `tipo_movimiento` in ('salida_produccion','embarque','ajuste_salida') and `almacen_origen_id` is not null and `almacen_destino_id` is null or `tipo_movimiento` = 'traspaso' and `almacen_origen_id` is not null and `almacen_destino_id` is not null and `almacen_origen_id` <> `almacen_destino_id` or `tipo_movimiento` = 'detector_metales' and `almacen_origen_id` is not null and `almacen_origen_id` = `almacen_destino_id`),
  CONSTRAINT `chk_movimiento_orden` CHECK (`tipo_movimiento` = 'embarque' and `po_folio` is not null or `tipo_movimiento` <> 'embarque' and `po_folio` is null),
  CONSTRAINT `chk_movimiento_referencia` CHECK (`tipo_movimiento` not in ('recepcion','maquila_iqf') or char_length(trim(`referencia`)) > 0),
  CONSTRAINT `chk_movimiento_motivo_ajuste` CHECK (`tipo_movimiento` not in ('ajuste_entrada','ajuste_salida') or char_length(trim(`motivo`)) > 0),
  CONSTRAINT `chk_movimiento_hora_proceso` CHECK (`tipo_movimiento` in ('salida_produccion','entrada_produccion') and `fecha_proceso` is not null and `fecha_proceso` = `fecha_movimiento` or `tipo_movimiento` not in ('salida_produccion','entrada_produccion') and `fecha_proceso` is null),
  CONSTRAINT `chk_movimiento_saldos_no_negativos` CHECK ((`saldo_origen_antes` is null or `saldo_origen_antes` >= 0) and (`saldo_origen_despues` is null or `saldo_origen_despues` >= 0) and (`saldo_destino_antes` is null or `saldo_destino_antes` >= 0) and (`saldo_destino_despues` is null or `saldo_destino_despues` >= 0)),
  CONSTRAINT `chk_movimiento_saldo_origen` CHECK (`tipo_movimiento` in ('salida_produccion','embarque','ajuste_salida','traspaso') and `saldo_origen_antes` is not null and `saldo_origen_despues` is not null and `saldo_origen_antes` >= `cantidad` and `saldo_origen_despues` = `saldo_origen_antes` - `cantidad` or `tipo_movimiento` = 'detector_metales' and `saldo_origen_antes` is not null and `saldo_origen_despues` is not null and `saldo_origen_despues` = `saldo_origen_antes` or `tipo_movimiento` in ('recepcion','maquila_iqf','entrada_produccion','ajuste_entrada') and `saldo_origen_antes` is null and `saldo_origen_despues` is null),
  CONSTRAINT `chk_movimiento_saldo_destino` CHECK (`tipo_movimiento` in ('recepcion','maquila_iqf','entrada_produccion','ajuste_entrada','traspaso') and `saldo_destino_antes` is not null and `saldo_destino_despues` is not null and `saldo_destino_despues` = `saldo_destino_antes` + `cantidad` or `tipo_movimiento` = 'detector_metales' and `saldo_destino_antes` is not null and `saldo_destino_despues` is not null and `saldo_destino_despues` = `saldo_destino_antes` or `tipo_movimiento` in ('salida_produccion','embarque','ajuste_salida') and `saldo_destino_antes` is null and `saldo_destino_despues` is null)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `movimientos`
--

LOCK TABLES `movimientos` WRITE;
/*!40000 ALTER TABLE `movimientos` DISABLE KEYS */;
INSERT INTO `movimientos` VALUES (1,'demo-1','T-001','FRESCA','recepcion',1200.000,'kg',NULL,1,'NR-1450',NULL,'','2026-12-01 07:30:00','2026-12-09 17:05:53',NULL,NULL,NULL,0.000,1200.000,1),(2,'demo-2','T-001','FRESCA','salida_produccion',1200.000,'kg',1,NULL,'',NULL,'','2026-12-01 08:15:00','2026-12-09 17:05:53','2026-12-01 08:15:00',1200.000,0.000,NULL,NULL,1),(3,'demo-3','T-090','FREN','maquila_iqf',40.000,'cubetas',NULL,3,'MAQ-22',NULL,'','2026-12-01 08:15:00','2026-12-09 17:05:53',NULL,NULL,NULL,0.000,40.000,1),(4,'demo-4','T-101','FDES','entrada_produccion',1200.000,'kg',NULL,2,'',NULL,'','2026-12-01 11:40:00','2026-12-09 17:05:53','2026-12-01 11:40:00',NULL,NULL,0.000,1200.000,1),(5,'demo-5','T-102','FC12N','maquila_iqf',24.000,'cubetas',NULL,3,'MAQ-23',NULL,'','2026-12-01 11:40:00','2026-12-09 17:05:53',NULL,NULL,NULL,0.000,24.000,1),(6,'demo-6','T-102','FC12N','detector_metales',24.000,'cubetas',3,3,'',NULL,'','2026-12-01 13:00:00','2026-12-09 17:05:53',NULL,24.000,24.000,24.000,24.000,1),(7,'demo-7','T-101','FDES','salida_produccion',1200.000,'kg',2,NULL,'',NULL,'','2026-12-02 09:00:00','2026-12-09 17:05:53','2026-12-02 09:00:00',1200.000,0.000,NULL,NULL,1),(8,'demo-8','T-102','FC12N','traspaso',24.000,'cubetas',3,4,'',NULL,'','2026-12-02 10:30:00','2026-12-09 17:05:53',NULL,24.000,0.000,0.000,24.000,1),(9,'demo-9','T-090','FREN','detector_metales',20.000,'cubetas',3,3,'',NULL,'','2026-12-03 07:30:00','2026-12-09 17:05:53',NULL,40.000,40.000,40.000,40.000,1),(10,'demo-10','T-090','FREN','traspaso',20.000,'cubetas',3,4,'',NULL,'','2026-12-03 07:45:00','2026-12-09 17:05:53',NULL,40.000,20.000,0.000,20.000,1),(11,'demo-11','T-090','FREN','embarque',20.000,'cubetas',4,NULL,'','PO-305','','2026-12-03 08:05:00','2026-12-09 17:05:53',NULL,20.000,0.000,NULL,NULL,1),(12,'f7b42ba8-2042-4d43-aec8-49da877531c8','T-103','FRESCA','recepcion',2500.000,'kg',NULL,1,'NR-02',NULL,'','2026-12-10 10:32:17','2026-12-10 16:32:17',NULL,NULL,NULL,0.000,2500.000,1),(13,'8279d8f4-1196-47ba-befc-3b7ee2f79f83','T-104','FRESCA','recepcion',1000.000,'kg',NULL,1,'NR-59',NULL,'','2026-12-10 10:32:55','2026-12-10 16:32:55',NULL,NULL,NULL,0.000,1000.000,1),(14,'307df78d-eea3-4613-a8c0-18c2a0d1b7a6','T-103','FRESCA','salida_produccion',2500.000,'kg',1,NULL,'',NULL,'','2026-12-10 10:33:04','2026-12-10 16:33:04','2026-12-10 10:33:04',2500.000,0.000,NULL,NULL,1),(15,'5efe8d2c-f304-4115-b6fe-5383debeb454','T-105','FDES','entrada_produccion',2500.000,'kg',NULL,2,'',NULL,'','2026-12-10 10:33:43','2026-12-10 16:33:43','2026-12-10 10:33:43',NULL,NULL,0.000,2500.000,1),(16,'2b676c31-5a8a-48ee-9836-28929f561f56','T-104','FRESCA','salida_produccion',1000.000,'kg',1,NULL,'',NULL,'','2026-12-10 10:33:56','2026-12-10 16:33:56','2026-12-10 10:33:56',1000.000,0.000,NULL,NULL,1);
/*!40000 ALTER TABLE `movimientos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ordenes_compra`
--

DROP TABLE IF EXISTS `ordenes_compra`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ordenes_compra` (
  `clave` varchar(40) NOT NULL,
  `cliente` varchar(160) NOT NULL,
  `producto_clave` varchar(32) NOT NULL,
  `cantidad` decimal(14,3) NOT NULL,
  `unidad` varchar(32) NOT NULL,
  `estado` enum('Abierta','Surtida','Cancelada') NOT NULL DEFAULT 'Abierta',
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`clave`),
  KEY `fk_orden_producto` (`producto_clave`),
  CONSTRAINT `fk_orden_producto` FOREIGN KEY (`producto_clave`) REFERENCES `productos` (`clave`),
  CONSTRAINT `chk_orden_cantidad` CHECK (`cantidad` > 0),
  CONSTRAINT `chk_orden_cliente` CHECK (char_length(trim(`cliente`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ordenes_compra`
--

LOCK TABLES `ordenes_compra` WRITE;
/*!40000 ALTER TABLE `ordenes_compra` DISABLE KEYS */;
INSERT INTO `ordenes_compra` VALUES ('PO-305','Cliente de ejemplo','FREN',20.000,'cubetas','Surtida','2026-12-09 17:05:52'),('PO-310','Cliente de ejemplo','FC12N',30.000,'cubetas','Abierta','2026-12-09 17:05:52'),('PO-999','Pedido cancelado de ejemplo','FPUR',5.000,'barriles','Cancelada','2026-12-09 17:05:52');
/*!40000 ALTER TABLE `ordenes_compra` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `procesos_produccion`
--

DROP TABLE IF EXISTS `procesos_produccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `procesos_produccion` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `movimiento_salida_id` bigint(20) unsigned NOT NULL,
  `movimiento_entrada_id` bigint(20) unsigned DEFAULT NULL,
  `estado` enum('Pendiente','Completado','Diferencia') NOT NULL DEFAULT 'Pendiente',
  `diferencia_kg` decimal(14,3) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `movimiento_salida_id` (`movimiento_salida_id`),
  UNIQUE KEY `movimiento_entrada_id` (`movimiento_entrada_id`),
  CONSTRAINT `fk_proceso_entrada` FOREIGN KEY (`movimiento_entrada_id`) REFERENCES `movimientos` (`id`),
  CONSTRAINT `fk_proceso_salida` FOREIGN KEY (`movimiento_salida_id`) REFERENCES `movimientos` (`id`),
  CONSTRAINT `chk_proceso_movimientos` CHECK (`movimiento_entrada_id` is null or `movimiento_entrada_id` <> `movimiento_salida_id`),
  CONSTRAINT `chk_proceso_estado` CHECK (`estado` = 'Pendiente' and `movimiento_entrada_id` is null or `estado` in ('Completado','Diferencia') and `movimiento_entrada_id` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `procesos_produccion`
--

LOCK TABLES `procesos_produccion` WRITE;
/*!40000 ALTER TABLE `procesos_produccion` DISABLE KEYS */;
INSERT INTO `procesos_produccion` (`id`,`movimiento_salida_id`,`movimiento_entrada_id`,`estado`) VALUES (1,2,4,'Completado'),(2,7,NULL,'Pendiente'),(3,14,15,'Completado'),(4,16,NULL,'Pendiente');
/*!40000 ALTER TABLE `procesos_produccion` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `resultados_produccion`
--

DROP TABLE IF EXISTS `resultados_produccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `resultados_produccion` (
  `proceso_id` bigint(20) unsigned NOT NULL,
  `movimiento_id` bigint(20) unsigned NOT NULL,
  `kilogramos_ocupados` decimal(14,3) DEFAULT NULL,
  PRIMARY KEY (`proceso_id`,`movimiento_id`),
  UNIQUE KEY `movimiento_id` (`movimiento_id`),
  CONSTRAINT `fk_resultado_produccion_movimiento` FOREIGN KEY (`movimiento_id`) REFERENCES `movimientos` (`id`),
  CONSTRAINT `fk_resultado_produccion_proceso` FOREIGN KEY (`proceso_id`) REFERENCES `procesos_produccion` (`id`),
  CONSTRAINT `chk_resultado_kilogramos_ocupados` CHECK (`kilogramos_ocupados` is null or `kilogramos_ocupados` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Backfill existing production results.
--

INSERT INTO `resultados_produccion` (`proceso_id`, `movimiento_id`)
SELECT `id`, `movimiento_entrada_id`
FROM `procesos_produccion`
WHERE `movimiento_entrada_id` IS NOT NULL;

--
-- Table structure for table `productos`
--

DROP TABLE IF EXISTS `productos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `productos` (
  `clave` varchar(32) NOT NULL,
  `descripcion` varchar(180) NOT NULL,
  `corte` varchar(100) NOT NULL DEFAULT '',
  `medida` varchar(100) NOT NULL DEFAULT '',
  `azucar` varchar(100) NOT NULL DEFAULT '',
  `presentacion` varchar(120) NOT NULL,
  `unidad` varchar(32) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`clave`),
  CONSTRAINT `chk_producto_descripcion` CHECK (char_length(trim(`descripcion`)) > 0),
  CONSTRAINT `chk_producto_presentacion` CHECK (char_length(trim(`presentacion`)) > 0),
  CONSTRAINT `chk_producto_unidad` CHECK (char_length(trim(`unidad`)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `productos`
--

LOCK TABLES `productos` WRITE;
/*!40000 ALTER TABLE `productos` DISABLE KEYS */;
INSERT INTO `productos` VALUES ('FC12N','Fresa cubo 1/2 natural','Cubo 1/2','Natural','Sin azúcar','Cubeta 30 lbs','cubetas',1),('FC38A','Fresa cubo 3/8 con azúcar 4+1','Cubo 3/8','4+1','Con azúcar','Cubeta 28 lbs','cubetas',1),('FDES','Fresa despatada (semi PT)','Despatada','Granel','Sin azúcar','Granel kg','kg',1),('FPUR','Puré de fresa natural','Puré','Natural','Sin azúcar','Barril 400 lbs','barriles',1),('FREN','Fresa entera natural','Entera','Natural','Sin azúcar','Cubeta 30 lbs','cubetas',1),('FRESCA','Fresa fresca recibida','Fresca','kg','Sin azúcar','Granel','kg',1);
/*!40000 ALTER TABLE `productos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `secuencias_folios`
--

DROP TABLE IF EXISTS `secuencias_folios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `secuencias_folios` (
  `tipo` enum('tarima','orden_compra') NOT NULL,
  `ultimo_numero` bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`tipo`),
  CONSTRAINT `chk_secuencia_folio_no_negativa` CHECK (`ultimo_numero` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `secuencias_folios`
--

LOCK TABLES `secuencias_folios` WRITE;
/*!40000 ALTER TABLE `secuencias_folios` DISABLE KEYS */;
INSERT INTO `secuencias_folios` VALUES ('tarima',105),('orden_compra',999);
/*!40000 ALTER TABLE `secuencias_folios` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `usuarios`
--

DROP TABLE IF EXISTS `usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuarios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre_usuario` varchar(80) NOT NULL,
  `nombre_visible` varchar(140) NOT NULL,
  `rol` enum('operador','supervisor','gerencia') NOT NULL,
  `hash_contrasena` varchar(255) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `es_demo` tinyint(1) NOT NULL DEFAULT 0,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre_usuario` (`nombre_usuario`),
  CONSTRAINT `chk_usuario_nombre` CHECK (char_length(trim(`nombre_usuario`)) > 0),
  CONSTRAINT `chk_usuario_nombre_visible` CHECK (char_length(trim(`nombre_visible`)) > 0)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `usuarios`
--

LOCK TABLES `usuarios` WRITE;
/*!40000 ALTER TABLE `usuarios` DISABLE KEYS */;
INSERT INTO `usuarios` VALUES (1,'operador','Operador de planta','operador','$2y$12$iCdxkt281tmDuC5fGkU/.eyL4D/yj9zQDGHHIR4dW3aoxkLogNxl2',1,1,'2026-12-09 17:05:52'),(2,'supervisor','Supervisor de almacén','supervisor','$2y$12$coxPirDvuPSs0oRelVOuwek3afo2kxZGPg2AcyiLWx1MhaisIipQq',1,1,'2026-12-09 17:05:52'),(3,'gerencia','Gerencia','gerencia','$2y$12$bRN75GcBvwQCmRFyd6oDOOF.C.GM.veAgI39tS5tofGmc4jlP1eR.',1,1,'2026-12-09 17:05:52');
/*!40000 ALTER TABLE `usuarios` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-14 23:17:45

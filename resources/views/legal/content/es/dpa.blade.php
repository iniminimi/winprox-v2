<h2>1. Partes</h2>

<p>El presente acuerdo de tratamiento de datos se celebra entre:</p>

<p><strong>Cliente / administrador (inquilino)</strong><br>
(el responsable del tratamiento)</p>

<p>y</p>

@include('partials.wp-legal-operator')

<p>(en adelante «WinProx», el encargado del tratamiento)</p>

<p>
    Este acuerdo se rige por el Reglamento (UE) 2016/679 (RGPD) y la legislación federal belga de protección de datos (Ley de 30 de julio de 2018); implementa el artículo 28 del RGPD para el tratamiento siguiendo las instrucciones del cliente.
</p>

<h2>2. Objeto</h2>

<p>
    WinProx trata datos personales siguiendo las instrucciones del cliente en relación con el uso de la plataforma para
    la gestión de instalaciones, informes de incidencias mediante QR y seguimiento de incidencias y tareas, y — si está
    activado — fichaje opcional (Time), mediciones de unidad, ESG/cumplimiento opcionales e IoT Connect (eventos de sensores al flujo de trabajo).
</p>

<h2>3. Finalidad del tratamiento</h2>

<p>El tratamiento incluye:</p>

<ul>
    <li>gestión de incidencias y tareas.</li>
    <li>registro de comprobaciones de unidad (OK/No OK vía QR de unidad), si están activadas en categoría y unidad.</li>
    <li>registro de mediciones de unidad (lecturas vía QR de unidad), si están activadas en categoría y unidad.</li>
    <li>gestión de usuarios y equipos internos.</li>
    <li>gestión de trabajadores (sin inicio de sesión) y asignación a tareas.</li>
    <li>cola temporal en el dispositivo del ejecutor hasta sincronizar las acciones de campo (tareas, avisos, fotos, controles de unidad).</li>
    <li>fichaje opcional (Time): entrada/salida, presencia, parte de horas (incluidos posibles minutos de pausa de equipo), vinculación de dispositivo, GPS opcional al fichar, consulta de Mis horas en Clock Point, cuadrante y ausencias (permiso, compensación, baja) que introduce el cliente, Mi cuadrante en Clock Point y consultas registradas de la lista de evacuación (si está activada).</li>
    <li>gestión de ubicaciones y unidades.</li>
    <li>gestión de clientes y sus direcciones de trabajo (Checkmate).</li>
    <li>envío de notificaciones por correo electrónico siguiendo las instrucciones del cliente.</li>
    <li>registro de actividad y seguridad.</li>
    <li>registro y seguimiento de mediciones ESG/cumplimiento (si el módulo está activado).</li>
    <li>procesamiento de eventos IoT (alarmas a incidencias/tareas; mediciones a ESG si está configurado).</li>
</ul>

<h2>4. Tipos de datos</h2>

<ul>
    <li>datos de identificación (nombre, dirección de correo electrónico, número de teléfono cuando se introduzcan).</li>
    <li>datos de ubicación y unidades (direcciones, detalles de ubicación).</li>
    <li>datos de clientes y direcciones de trabajo (nombre del cliente, persona de contacto, dirección, marcador GPS) — Checkmate.</li>
    <li>datos de incidencias y tareas (incluidas fotos y descripciones).</li>
    <li>datos de comprobación de unidad (resultado, marca de tiempo, unidad, GPS opcional, ejecutor).</li>
    <li>datos de mediciones de unidad (campo, valor, fecha/hora, unidad, origen, ejecutor o usuario opcional).</li>
    <li>datos de trabajadores e informantes QR, en la medida en que los recopile el cliente (incluidos borradores temporales a la espera de confirmación por correo).</li>
    <li>datos Time/Clock Point (presencia, dispositivo vinculado, PIN hasheado si se configura, clave de acceso si está activada (clave pública, sin datos biométricos), GPS opcional al fichar, minutos de pausa en el parte incluido el mínimo de equipo aplicado — sin evento CIAO extra, cuadrante y ausencias que introduce el cliente, auditoría de consultas de la lista de evacuación).</li>
    <li>datos de acceso y sesión.</li>
    <li>metadatos de suscripción y acceso.</li>
    <li>datos ESG/cumplimiento (definiciones de indicadores, valores de medición, vínculos, seguimiento de umbrales y atribución opcional a trabajadores).</li>
    <li>datos IoT (pasarelas, mapeos de sensores, reglas de alarma, estados de eventos; sin volcado de series temporales).</li>
    <li>funciones opcionales que activa el cliente: mensajes entre operarios y oficina (texto, remitente, destinatario, hora), fotos del álbum por unidad con las direcciones de correo receptoras y fotos de cámara cifradas (Trace).</li>
</ul>

<h2>5. Obligaciones de WinProx</h2>

<p>WinProx deberá:</p>

<ul>
    <li>tratar los datos únicamente siguiendo las instrucciones del cliente.</li>
    <li>implementar medidas de seguridad adecuadas.</li>
    <li>restringir el acceso a personas autorizadas.</li>
    <li>garantizar la confidencialidad.</li>
</ul>

<h2>6. Seguridad</h2>

<p>WinProx proporciona, entre otras cosas:</p>

<ul>
    <li>aislamiento por inquilino.</li>
    <li>control de acceso.</li>
    <li>registro de actividad.</li>
    <li>copias de seguridad diarias automáticas a través del proveedor de hosting (Cloud86), retenidas 7 días.</li>
    <li>objetivos de recuperación: RPO ≈ 24 horas (pérdida máxima desde la última copia nocturna); RTO best effort, normalmente en 1 día laborable.</li>
</ul>

<h2>7. {{ __('legal.documents.subprocessors') }}</h2>

<p>
    WinProx puede utilizar terceros para alojamiento, infraestructura, correo electrónico, (cuando se utilice) pagos y (cuando se utilice) inicio de sesión con Microsoft.
</p>

<p>
    Estas partes se seleccionan cuidadosamente y están sujetas a garantías contractuales adecuadas. Un resumen actualizado está disponible en
    <a href="{{ route('legal.subprocessors') }}">{{ __('legal.documents.subprocessors') }}</a>.
</p>

<h2>8. Violaciones de datos</h2>

<p>
    WinProx informará al cliente sin dilación indebida en caso de una violación de seguridad de datos personales.
</p>

<h2>9. Derechos de los interesados</h2>

<p>
    WinProx apoya al cliente en la gestión de solicitudes de los interesados, entre otros mediante
    funciones de la plataforma para exportación (Ajustes → Privacidad y exportación de datos), desactivación de usuarios
    y eliminación autoservicio de la organización (Suscripción), según se describe en la
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a>.
</p>

<h2>10. Plazos de conservación</h2>

<p>
    Los datos se conservan conforme a la política de retención descrita en la
    <a href="{{ route('legal.privacy') }}">{{ __('legal.documents.privacy') }}</a>, incluidos:
</p>
<ul>
    <li>cuentas de usuario: activas + 24 meses.</li>
    <li>incidencias y tareas: duración del contrato + 36 meses.</li>
    <li>comprobaciones de unidad: mismo plazo que incidencias y tareas.</li>
    <li>avisos QR no confirmados (retención de correo): hasta que caduque el enlace de confirmación (normalmente 60 minutos), luego eliminación incluidas las fotos; filas de retención confirmadas hasta 7 días.</li>
    <li>registros: 6 meses.</li>
    <li>fotos: 24 meses tras el cierre.</li>
    <li>mediciones (clima interior Sense, mediciones de unidad y mediciones ESG): 12 meses después de la medición más antigua, los primeros 6 meses se ofrecen durante un mes como archivo zip en Suscripción; después se eliminan esas mediciones y el archivo. Esto se repite, de modo que siempre quedan disponibles al menos 6 meses de mediciones. Las tareas de seguimiento de una medición siguen el plazo de incidencias y tareas.</li>
    <li>eventos IoT y metadatos de pasarela/sensor: duración del contrato + 36 meses (salvo eliminación anterior del inquilino).</li>
    <li>copias de seguridad operativas de infraestructura (hosting/Cloud86): 7 días.</li>
    <li>instantánea SQL técnica tras la eliminación completa de la organización (sin multimedia): máx. 30 días.</li>
    <li>mensajes: 90 días; álbum de fotos por unidad: 7 días; fotos de cámara (Trace): 7 días.</li>
</ul>

<h2>11. Fin del acuerdo</h2>

<p>
    Tras la finalización del uso de la plataforma:
</p>

<ul>
    <li>el cliente puede exportar datos mediante la plataforma (JSON/ZIP) antes de la eliminación.</li>
    <li>el cliente (administrador) puede iniciar una eliminación completa del inquilino en autoservicio (prueba: ejecución tras confirmación por correo; de pago: plazo de 7 días y ejecución por la administración de WinProx).</li>
    <li>WinProx puede, ante una prueba caducada sin suscripción y tras aviso, eliminar la organización automáticamente.</li>
    <li>los datos en vivo se eliminan de forma definitiva; una instantánea SQL técnica sin archivos multimedia se conserva máx. 30 días y después se destruye.</li>
    <li>los demás datos se eliminan o anonimizan conforme a la política de retención, sin perjuicio de obligaciones legales de conservación o litigation holds.</li>
</ul>

<h2>12. Responsabilidad</h2>

<p>
    La responsabilidad de WinProx está limitada según lo establecido en las
    <a href="{{ route('legal.terms') }}">{{ __('legal.documents.terms') }}</a>.
</p>

<h2>13. Ley aplicable</h2>

<p>
    Este acuerdo se rige por la legislación belga.
</p>

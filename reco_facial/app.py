from flask import Flask, request, jsonify
from flask_cors import CORS
import requests
import face_recognition
import numpy as np
import base64
import cv2
import traceback

app = Flask(__name__)
CORS(app)

@app.route('/verificar-rostro', methods=['POST'])
def verificar_rostro():
    try:
        data = request.get_json()
        if not data:
            return jsonify({"coincide": False, "mensaje": "No se recibió JSON válido"}), 200

        print("📥 Datos recibidos en /verificar-rostro:", data)

        id_visitante = data.get('id_visitante')
        imagen_capturada = data.get("imagen_capturada")
        token = data.get("token")
        nombre = data.get("nombre_visitante")

        if not id_visitante or not imagen_capturada or not token:
            return jsonify({"coincide": False, "mensaje": "Faltan datos requeridos"}), 200

        # Obtener la foto del visitante desde Laravel
        url_laravel = f"http://localhost:8000/api/foto-visitante/{id_visitante}"
        headers = {
            'Authorization': f'Bearer {token}'
        }

        print(f"🌐 Solicitando foto del visitante desde: {url_laravel}")
        response = requests.get(url_laravel, headers=headers)

        if response.status_code != 200:
            return jsonify({
                "coincide": False,
                "mensaje": "No se pudo obtener la foto del visitante desde el sistema"
            }), 200

        # Procesar imagen del visitante (binaria)
        np_arr = np.frombuffer(response.content, np.uint8)
        foto_visitante = cv2.imdecode(np_arr, cv2.IMREAD_COLOR)

        # Procesar imagen capturada (base64)
        try:
            header, encoded_capturada = imagen_capturada.split(",", 1)
            imagen_bytes2 = base64.b64decode(encoded_capturada)
            np_arr2 = np.frombuffer(imagen_bytes2, np.uint8)
            foto_capturada = cv2.imdecode(np_arr2, cv2.IMREAD_COLOR)
        except Exception:
            return jsonify({
                "coincide": False,
                "mensaje": "Error al procesar la imagen capturada"
            }), 200

        # Codificaciones de rostro
        # Obtener codificaciones de rostros
        rostro_visitante = face_recognition.face_encodings(foto_visitante)
        rostro_capturado = face_recognition.face_encodings(foto_capturada)

        if not rostro_visitante:
            print("❗ No se detectó rostro en la imagen registrada")
            return jsonify({
                "coincide": False,
                "mensaje": "No se detectó rostro en la imagen registrada ❌"
            }), 200

        if not rostro_capturado:
            print("❗ No se detectó rostro en la imagen de la cámara")
            return jsonify({
                "coincide": False,
                "mensaje": "No se detectó rostro en la imagen de la cámara ❌"
            }), 200

        # Comparar rostros
        resultado = face_recognition.compare_faces(
            [rostro_visitante[0]], rostro_capturado[0]
        )[0]

        if resultado:
            return jsonify({
                "coincide": True,
                "nombre": nombre,
                "mensaje": "Autorizado ✅"
            })
        else:
            return jsonify({
                "coincide": False,
                "mensaje": "No es la persona registrada ❌"
            }), 200  # 👈 Esto también es importante: devolver 200 aunque no coincida


    except Exception as e:
        print("❌ Error en /verificar-rostro:", e)
        traceback.print_exc()
        return jsonify({
            "coincide": False,
            "mensaje": "Error al procesar la solicitud"
        }), 200

if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5051, debug=True)

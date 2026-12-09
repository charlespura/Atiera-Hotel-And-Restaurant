"""ATIERA face service: face recognition for the Python clock-in page (public/hr3/time-check/clockin-python.php).

Runs entirely on this computer, with no cloud service: OpenCV YuNet finds faces, OpenCV SFace tells people
apart, and Google MediaPipe measures blinks and head turns for the live check.
"""
__version__ = "2.0.0"

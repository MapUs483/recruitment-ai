import hmac
import logging
import os

from dotenv import load_dotenv

load_dotenv()  # phải chạy trước khi import cv_parser/matcher (đọc AI_MODEL lúc import)

from fastapi import FastAPI, Header, HTTPException  # noqa: E402

from cv_parser import ParserError, ParserUnavailable, parse_cv, parse_cv_image  # noqa: E402
from matcher import match_cv_job  # noqa: E402
from schemas import MatchRequest, MatchResponse, ParseImageRequest, ParseRequest, ParseResponse  # noqa: E402

logger = logging.getLogger("ai-service")

app = FastAPI(title="CV Matching AI Service")


def verify_token(token: str | None) -> None:
    expected = os.getenv("AI_SERVICE_TOKEN")
    if not expected:
        logger.error("AI_SERVICE_TOKEN is not configured on the AI service.")
        raise HTTPException(
            status_code=500,
            detail="AI service authentication is not configured.",
        )
    if not token or not hmac.compare_digest(token.encode(), expected.encode()):
        raise HTTPException(status_code=401, detail="Unauthorized")


@app.get("/health")
def health():
    return {"status": "ok", "service": "ai-service"}


# Dùng `def` thường: FastAPI chạy trong threadpool nên cuộc gọi chặn của SDK không làm treo service.
@app.post("/parse", response_model=ParseResponse)
def parse(request: ParseRequest, x_internal_token: str | None = Header(default=None)):
    verify_token(x_internal_token)

    try:
        return parse_cv(request.text, request.skills)
    except ParserUnavailable as exc:
        logger.warning("AI unavailable: %s", exc)
        raise HTTPException(status_code=503, detail="AI service is temporarily unavailable.")
    except ParserError as exc:
        logger.warning("AI result unusable: %s", exc)
        raise HTTPException(status_code=502, detail="AI returned an unusable result.")


@app.post("/parse-image", response_model=ParseResponse)
def parse_image(request: ParseImageRequest, x_internal_token: str | None = Header(default=None)):
    verify_token(x_internal_token)

    try:
        return parse_cv_image(request.image_base64, request.mime_type, request.skills)
    except ParserUnavailable as exc:
        logger.warning("AI unavailable: %s", exc)
        raise HTTPException(status_code=503, detail="AI service is temporarily unavailable.")
    except ParserError as exc:
        logger.warning("AI result unusable: %s", exc)
        raise HTTPException(status_code=502, detail="AI returned an unusable result.")


@app.post("/match", response_model=MatchResponse)
def match(request: MatchRequest, x_internal_token: str | None = Header(default=None)):
    verify_token(x_internal_token)

    try:
        return match_cv_job(request)
    except ParserUnavailable as exc:
        logger.warning("AI unavailable: %s", exc)
        raise HTTPException(status_code=503, detail="AI service is temporarily unavailable.")
    except ParserError as exc:
        logger.warning("AI result unusable: %s", exc)
        raise HTTPException(status_code=502, detail="AI returned an unusable result.")
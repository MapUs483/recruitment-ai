import json
import os

import httpx
from google import genai
from google.genai import errors, types


class ParserUnavailable(Exception):
    """AI chưa sẵn sàng: thiếu khóa API, mất kết nối, quá tải."""


class ParserError(Exception):
    """AI trả về kết quả không dùng được."""


def build_bytes_part(data: bytes, mime_type: str) -> types.Part:
    """Tạo Part đa phương thức từ bytes và MIME type để gửi kèm prompt cho Gemini."""
    return types.Part.from_bytes(data=data, mime_type=mime_type)


def generate_json(
    *,
    model: str,
    system: str,
    user_content: str | list,
    json_schema: dict,
    max_output_tokens: int,
    temperature: float | None = None,
    timeout_ms: int = 45_000,
) -> dict:
    """Gọi Gemini, ép kết quả trả về là JSON theo json_schema và trả về dict."""
    api_key = os.getenv("AI_API_KEY")
    if not api_key:
        raise ParserUnavailable("AI_API_KEY is not configured")

    client = genai.Client(
        api_key=api_key,
        http_options=types.HttpOptions(timeout=timeout_ms),  # mili giây
    )

    config = types.GenerateContentConfig(
        system_instruction=system,
        response_mime_type="application/json",
        response_json_schema=json_schema,
        max_output_tokens=max_output_tokens,
        temperature=temperature,
    )

    try:
        response = client.models.generate_content(
            model=model,
            contents=user_content,
            config=config,
        )
    except errors.APIError as exc:
        status = getattr(exc, "code", None)
        if status in (429, 500, 502, 503, 504):
            raise ParserUnavailable(f"AI API is busy or down (HTTP {status})") from exc
        raise ParserError(f"AI API error (HTTP {status})") from exc
    except (httpx.TransportError, TimeoutError) as exc:
        raise ParserUnavailable(f"cannot reach the AI API: {exc}") from exc

    candidate = response.candidates[0] if response.candidates else None
    if candidate is None:
        raise ParserError("AI returned no candidates (possibly blocked)")

    finish = str(getattr(candidate, "finish_reason", "") or "")
    if "MAX_TOKENS" in finish:
        raise ParserError("AI output was cut off")

    text = response.text
    if not text:
        raise ParserError("AI did not return structured data")

    try:
        data = json.loads(text)
    except json.JSONDecodeError as exc:
        raise ParserError("AI returned invalid JSON") from exc

    if not isinstance(data, dict):
        raise ParserError("AI returned an unexpected JSON shape")
    return data
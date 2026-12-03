import base64
import binascii

from pydantic import BaseModel, Field, model_validator

MAX_CV_FILE_BYTES = 15 * 1024 * 1024  # 15 MB decoded
MAX_CV_BASE64_LENGTH = 20_500_000  # ~15 MB * 4 / 3 + padding


# ===== Sprint 3: phân tích CV =====
class ParseRequest(BaseModel):
    text: str = Field(min_length=1, max_length=20000)
    skills: list[str] = Field(default_factory=list, max_length=500)  # danh mục kỹ năng chuẩn của hệ thống


class ParseImageRequest(BaseModel):
    image_base64: str = Field(min_length=1, max_length=10_000_000)
    mime_type: str = Field(pattern=r"^image/(jpeg|png|webp)$")
    skills: list[str] = Field(default_factory=list, max_length=500)


class ParseCvRequest(BaseModel):
    """Unified CV parse request: accepts raw_text and/or base64-encoded PDF/image file."""

    raw_text: str | None = Field(default=None, max_length=20000)
    file_base64: str | None = Field(default=None, max_length=MAX_CV_BASE64_LENGTH)
    file_mime_type: str | None = Field(
        default=None,
        pattern=r"^(application/pdf|image/(jpeg|png|webp))$",
    )
    skills: list[str] = Field(default_factory=list, max_length=500)

    @model_validator(mode="after")
    def validate_source(self) -> "ParseCvRequest":
        has_text = bool(self.raw_text and self.raw_text.strip())
        has_file = bool(self.file_base64)

        if has_file and not self.file_mime_type:
            raise ValueError("file_mime_type is required when file_base64 is provided")
        if self.file_mime_type and not has_file:
            raise ValueError("file_base64 is required when file_mime_type is provided")
        if not has_text and not has_file:
            raise ValueError("At least one of raw_text or file_base64 + file_mime_type is required")

        if has_file and self.file_base64 is not None:
            try:
                decoded = base64.b64decode(self.file_base64, validate=True)
            except (binascii.Error, ValueError) as exc:
                raise ValueError("file_base64 must be valid base64") from exc
            if not decoded:
                raise ValueError("file_base64 must not be empty")
            if len(decoded) > MAX_CV_FILE_BYTES:
                raise ValueError("Decoded file exceeds 15MB limit")

        return self


class ExperienceItem(BaseModel):
    company: str = ""
    position: str = ""
    years: float | None = None
    description: str | None = None


class EducationItem(BaseModel):
    school: str = ""
    major: str = ""
    degree: str | None = None
    start_year: int | None = None
    end_year: int | None = None


class ParseResponse(BaseModel):
    skills: list[str] = Field(default_factory=list)
    experiences: list[ExperienceItem] = Field(default_factory=list)
    educations: list[EducationItem] = Field(default_factory=list)
    raw_text: str | None = None


class ParseCvResponse(BaseModel):
    summary: str | None = None
    skills: list[str] = Field(default_factory=list)
    experiences: list[ExperienceItem] = Field(default_factory=list)
    educations: list[EducationItem] = Field(default_factory=list)
    extracted_text: str = ""


# ===== Sprint 4: Matching CV - Job =====
class MatchSkill(BaseModel):
    name: str = Field(max_length=100)
    importance: int = Field(default=2, ge=1, le=3)  # 1 thấp, 2 trung bình, 3 cao
    required: bool = False


class MatchJob(BaseModel):
    title: str = Field(max_length=255)
    description: str = Field(default="", max_length=8000)
    skills: list[MatchSkill] = Field(default_factory=list, max_length=50)


class MatchExperience(BaseModel):
    company: str = Field(default="", max_length=255)
    position: str = Field(default="", max_length=255)
    years: float | None = None
    description: str | None = Field(default=None, max_length=3000)


class MatchEducation(BaseModel):
    school: str = Field(default="", max_length=255)
    major: str = Field(default="", max_length=255)
    degree: str | None = Field(default=None, max_length=255)
    start_year: int | None = None
    end_year: int | None = None


class MatchCv(BaseModel):
    summary: str | None = Field(default=None, max_length=3000)
    skills: list[str] = Field(default_factory=list, max_length=100)
    experiences: list[MatchExperience] = Field(default_factory=list, max_length=30)
    educations: list[MatchEducation] = Field(default_factory=list, max_length=20)


class MatchRequest(BaseModel):
    job: MatchJob
    cv: MatchCv


class MatchedCriterion(BaseModel):
    criterion: str = Field(max_length=300)
    evidence: str = Field(max_length=1000)


class MatchResponse(BaseModel):
    skill_score: float = Field(ge=0, le=100)
    experience_score: float = Field(ge=0, le=100)
    education_score: float = Field(ge=0, le=100)
    confidence: float = Field(ge=0, le=100)
    matched_criteria: list[MatchedCriterion] = Field(default_factory=list)
    missing_criteria: list[str] = Field(default_factory=list)
    explanation: str = ""
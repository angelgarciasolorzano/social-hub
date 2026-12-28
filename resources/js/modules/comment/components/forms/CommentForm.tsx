import type { Dispatch, JSX, SetStateAction, SubmitEvent } from "react";
import { useState } from "react";

import type { InertiaFormProps } from "@inertiajs/react";

import { store as storeComment } from "@/shared/wayfinder/actions/App/Modules/Comment/Controllers/CommentController";

import { CharacterCounter, InputError } from "@/shared/components/form";
import { Input } from "@/shared/components/shadcn/ui/input";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";

import { COMMENT_CONTENT_MAX_LENGTH } from "../../constants/commentContent";
import type { CommentTypeValues } from "../../enums/commentType";
import type { CommentFormData } from "../../types/comment";

interface CommentFormProps {
  formComment: InertiaFormProps<CommentFormData>;
  commentableId: number;
  commentableType: CommentTypeValues;
  formId: string;
  uploadedComments?: () => void;
  setOpenModalComment: Dispatch<SetStateAction<boolean>>;
}

function CommentForm(props: CommentFormProps): JSX.Element {
  const {
    formComment,
    commentableId,
    commentableType,
    formId,
    uploadedComments,
    setOpenModalComment,
  } = props;

  const { clearErrors, data, setData, errors, submit } = formComment;

  const counterId = `${formId}-count`;

  const [serverError, setServerError] = useState<null | string>(null);

  const handleSubmit = (e: SubmitEvent<HTMLFormElement>): void => {
    e.preventDefault();

    if (data.content.length > COMMENT_CONTENT_MAX_LENGTH) return;

    clearErrors();
    setServerError(null);

    submit(storeComment(), {
      onHttpException: (response) => {
        setServerError(
          response.status === 429
            ? "Estás comentando demasiado rápido. Espera un momento e inténtalo de nuevo."
            : "No se pudo publicar el comentario. Inténtalo de nuevo.",
        );

        return false;
      },
      onNetworkError: () => {
        setServerError("No se pudo conectar con el servidor. Revisa tu conexión.");

        return false;
      },
      onSuccess: () => {
        if (uploadedComments) uploadedComments();

        setOpenModalComment(false);
      },
      preserveScroll: true,
      reset: ["content"],
    });
  };

  return (
    <form id={formId} className="mt-2" onSubmit={handleSubmit}>
      <div className="flex flex-col justify-center gap-2">
        <Input name="commentable_type" type="hidden" value={commentableType} />

        <Input name="commentable_id" type="hidden" value={commentableId} />

        <Textarea
          name="content"
          aria-describedby={counterId}
          className="min-h-72 resize-none"
          onChange={(e) => {
            setData("content", e.target.value);
          }}
          placeholder="Escribe tu comentario"
        />

        <CharacterCounter
          id={counterId}
          current={data.content.length}
          max={COMMENT_CONTENT_MAX_LENGTH}
        />

        <InputError className="mt-1" message={errors.content} />

        <InputError className="mt-1" message={errors.commentable_id} />

        <InputError className="mt-1" message={serverError ?? undefined} role="alert" />
      </div>
    </form>
  );
}

export default CommentForm;

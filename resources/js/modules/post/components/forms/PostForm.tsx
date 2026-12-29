import type { JSX, SubmitEvent } from "react";

import type { InertiaFormProps } from "@inertiajs/react";

import { LabelForm } from "@/shared/components/form";
import InputError from "@/shared/components/form/InputError";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";

import { useTranslation } from "@/shared/hooks";

import { usePostImage } from "../../hooks/usePostImage";
import type { PostFormData } from "../../types/post";
import PostImageCard from "./PostImageCard";

interface PostFormProps {
  form: InertiaFormProps<PostFormData>;
  onSubmit: (event: SubmitEvent<HTMLFormElement>) => void;
}

function PostForm({ form, onSubmit }: PostFormProps): JSX.Element {
  const { data, errors, setData } = form;

  const { t } = useTranslation();

  const postImage = usePostImage(form);

  return (
    <form id="post-form" className="flex flex-col gap-5" onSubmit={onSubmit}>
      <>
        <div className="flex flex-col gap-2">
          <LabelForm error={errors.content} htmlFor="post-content">
            {t("post/form.fields.content")}
          </LabelForm>

          <Textarea
            id="post-content"
            name="content"
            className="min-h-32 resize-none"
            onChange={(event) => {
              setData("content", event.target.value);
            }}
            minLength={10}
            placeholder={t("post/form.fields.content_placeholder")}
            required
            value={data.content}
          />

          <InputError message={errors.content} />
        </div>

        <div className="space-y-1">
          <LabelForm className="mb-2" error={errors.image_file} htmlFor="post-image">
            {t("post/form.fields.image")}
          </LabelForm>

          <PostImageCard errorId="post-image-error" {...postImage} />

          <InputError id="post-image-error" message={errors.image_file} />
        </div>
      </>
    </form>
  );
}

export default PostForm;

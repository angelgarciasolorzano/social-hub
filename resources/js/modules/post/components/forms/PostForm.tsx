import type { Dispatch, JSX, SetStateAction, SubmitEvent } from "react";

import type { InertiaFormProps } from "@inertiajs/react";

import { store as storePost } from "@/shared/wayfinder/actions/App/Modules/Post/Controllers/PostController";

import { LabelForm } from "@/shared/components/form";
import InputError from "@/shared/components/form/InputError";
import { Textarea } from "@/shared/components/shadcn/ui/textarea";

import { useTranslation } from "@/shared/hooks";

import { usePostImage } from "../../hooks/usePostImage";
import type { PostFormData } from "../../types/post";
import PostImageCard from "./PostImageCard";

interface PostFormtProps {
  form: InertiaFormProps<PostFormData>;
  setOpen: Dispatch<SetStateAction<boolean>>;
}

function PostForm({ form, setOpen }: PostFormtProps): JSX.Element {
  const { submit, errors, setData } = form;

  const { t } = useTranslation();

  const postImage = usePostImage(form);

  const handleSubmit = (e: SubmitEvent<HTMLFormElement>): void => {
    e.preventDefault();

    submit(storePost(), {
      onSuccess: () => {
        setOpen(false);
        form.reset();
      },
      preserveScroll: true,
      reset: ["posts"],
    });
  };

  return (
    <form id="post-form" className="flex flex-col gap-5" onSubmit={handleSubmit}>
      <>
        <div className="flex flex-col gap-2">
          <LabelForm error={errors.content} htmlFor="post-content">
            {t("post/form.fields.content")}
          </LabelForm>

          <Textarea
            id="post-content"
            name="content"
            className="min-h-32 resize-none"
            onChange={(e) => {
              setData("content", e.target.value);
            }}
            minLength={10}
            placeholder={t("post/form.fields.content_placeholder")}
            required
            value={form.data.content}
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

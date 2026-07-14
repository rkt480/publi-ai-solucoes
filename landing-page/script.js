function getCrmApiUrl(endpoint) {
  const normalizedEndpoint = String(endpoint || "").replace(/^\/+/, "");
  const landingMarker = "/landing-page";
  const landingIndex = window.location.pathname.indexOf(landingMarker);

  if (landingIndex >= 0) {
    const projectPath = window.location.pathname.slice(0, landingIndex).replace(/\/+$/, "");
    return `${window.location.origin}${projectPath}/crm/api/${normalizedEndpoint}`;
  }

  return `/crm/api/${normalizedEndpoint}`;
}

function getWebhookUrl() {
  return getCrmApiUrl("leads.php");
}

let confirmationWhatsAppNumber = "";
const leadForm = document.querySelector("#leadForm");
const formSuccess = document.querySelector("#formSuccess");
const whatsappConfirm = document.querySelector("#whatsappConfirm");
const modal = document.querySelector("#lead-modal");
const openButtons = document.querySelectorAll("[data-open-form]");
const closeButtons = document.querySelectorAll("[data-close-form]");
const nextStepButton = document.querySelector("#nextStep");
const prevStepButton = document.querySelector("#prevStep");
const submitButton = document.querySelector("#submitLead");
const progressBar = document.querySelector("#progressBar");
const stepCounter = document.querySelector("#stepCounter");
const dynamicQuestions = document.querySelector("#dynamicQuestions");
const modalTitle = document.querySelector("#modalTitle");
const modalDescription = document.querySelector("#modalDescription");

let currentStep = 0;
let steps = [];
let formConfig = null;

function getCookieValue(name) {
  return document.cookie
    .split(";")
    .map((cookie) => cookie.trim())
    .find((cookie) => cookie.startsWith(`${name}=`))
    ?.split("=")
    .slice(1)
    .join("=") || "";
}

function getFacebookClickId(params) {
  const fbc = getCookieValue("_fbc");
  const fbclid = params.get("fbclid") || "";

  if (fbc || !fbclid) {
    return fbc;
  }

  return `fb.1.${Date.now()}.${fbclid}`;
}

function getTrackingParams() {
  const params = new URLSearchParams(window.location.search);

  return {
    utm_source: params.get("utm_source") || "",
    utm_medium: params.get("utm_medium") || "",
    utm_campaign: params.get("utm_campaign") || "",
    utm_content: params.get("utm_content") || "",
    utm_term: params.get("utm_term") || "",
    referrer: document.referrer || "",
    landing_path: `${window.location.pathname}${window.location.search}`,
    fbp: getCookieValue("_fbp"),
    fbc: getFacebookClickId(params),
  };
}

function getFormPayload(form) {
  const data = new FormData(form);
  const answers = {};

  (formConfig?.questions || []).forEach((question) => {
    if (!question.system) {
      answers[question.id] = data.get(`answer_${question.id}`) || "";
    }
  });

  return {
    name: data.get("name"),
    whatsapp: data.get("whatsapp"),
    company: data.get("company"),
    form_id: formConfig?.id || form.dataset.formId || "",
    answers,
    website: data.get("website") || "",
    page: window.location.href,
    ...getTrackingParams(),
    submittedAt: new Date().toISOString(),
  };
}

function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>\"]/g, (char) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
  })[char]);
}

function questionFieldHtml(question) {
  const name = question.system ? question.id : `answer_${question.id}`;
  const required = question.required ? " required" : "";
  const placeholder = escapeHtml(question.placeholder || "");

  if (question.type === "single_choice") {
    const options = (question.options || []).map((option) =>
      `<option value="${escapeHtml(option.id)}">${escapeHtml(option.label)}</option>`
    ).join("");
    return `<select name="${escapeHtml(name)}"${required}><option value="">Selecione</option>${options}</select>`;
  }

  if (question.type === "textarea") {
    return `<textarea name="${escapeHtml(name)}" placeholder="${placeholder}" rows="4"${required}></textarea>`;
  }

  const allowedTypes = ["text", "tel", "email", "number"];
  const type = allowedTypes.includes(question.type) ? question.type : "text";
  const autocomplete = question.id === "name" ? "name" : (question.id === "whatsapp" ? "tel" : (question.id === "company" ? "organization" : "off"));
  return `<input type="${type}" name="${escapeHtml(name)}" placeholder="${placeholder}" autocomplete="${autocomplete}"${required} />`;
}

function renderDynamicQuestions(config) {
  dynamicQuestions.innerHTML = (config.questions || []).map((question, index) => `
    <fieldset class="wizard-step${index === 0 ? " is-active" : ""}" data-step="${index}">
      <label>${escapeHtml(question.label)}${questionFieldHtml(question)}</label>
    </fieldset>
  `).join("");
  steps = Array.from(dynamicQuestions.querySelectorAll(".wizard-step"));
  modalTitle.textContent = config.title || "Entre em contato";
  modalDescription.textContent = config.description || "Preencha o formulário para continuar.";
  submitButton.textContent = config.submit_label || "Enviar";
  formSuccess.textContent = config.success_message || "Recebemos seu cadastro!";
  updateWizard();
}

async function loadPublicForm() {
  const requestedFormId = leadForm.dataset.formId || "orcamento-principal";
  try {
    const response = await fetch(getCrmApiUrl(`public-form.php?id=${encodeURIComponent(requestedFormId)}`), {
      headers: { Accept: "application/json" },
    });
    if (!response.ok) throw new Error(`Formulário indisponível (${response.status}).`);
    const data = await response.json();
    if (!data.ok || !Array.isArray(data.questions) || data.questions.length === 0) throw new Error("Formulário sem perguntas publicadas.");
    formConfig = data;
    renderDynamicQuestions(data);
  } catch (error) {
    stepCounter.textContent = "Formulário temporariamente indisponível.";
    nextStepButton.disabled = true;
    submitButton.disabled = true;
    console.error("Não foi possível carregar o formulário.", error);
  }
}

function getWhatsAppConfirmationUrl(payload) {
  if (!confirmationWhatsAppNumber) {
    return "";
  }

  const number = confirmationWhatsAppNumber.replace(/\D+/g, "");

  if (number.length < 12) {
    return "";
  }

  const message = `Olá! Me cadastrei na landing page da Publi AI Soluções e quero confirmar meu atendimento. Meu nome é ${payload.name || ""}.`;
  return `https://wa.me/${number}?text=${encodeURIComponent(message)}`;
}

function setWhatsAppConfirmState(payload = null) {
  if (!whatsappConfirm) {
    return;
  }

  const confirmationUrl = payload ? getWhatsAppConfirmationUrl(payload) : "";

  if (confirmationUrl) {
    whatsappConfirm.href = confirmationUrl;
    whatsappConfirm.textContent = "Confirmar pelo WhatsApp";
    whatsappConfirm.hidden = false;
    return;
  }

  whatsappConfirm.href = "#";
  whatsappConfirm.hidden = true;
}

function loadGoogleTagManager(containerId) {
  const gtmId = String(containerId || "").trim().toUpperCase();

  if (!/^GTM-[A-Z0-9]+$/.test(gtmId) || window.__publiGtmLoaded) {
    return;
  }

  window.__publiGtmLoaded = true;
  window.dataLayer = window.dataLayer || [];
  window.dataLayer.push({
    "gtm.start": new Date().getTime(),
    event: "gtm.js",
  });

  const firstScript = document.getElementsByTagName("script")[0];
  const gtmScript = document.createElement("script");
  gtmScript.async = true;
  gtmScript.src = `https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(gtmId)}`;
  firstScript.parentNode.insertBefore(gtmScript, firstScript);
}

async function loadPublicConfig() {
  try {
    const response = await fetch(getCrmApiUrl("public-config.php"), {
      headers: {
        Accept: "application/json",
      },
    });

    if (!response.ok) {
      return;
    }

    const data = await response.json();
    confirmationWhatsAppNumber = String(data.whatsapp_number || "");
    loadGoogleTagManager(data.google_tag_manager_id);
    setWhatsAppConfirmState();
  } catch (error) {
    console.error("Não foi possível carregar o número de WhatsApp.", error);
  }
}

function updateWizard() {
  if (steps.length === 0) {
    stepCounter.textContent = "Carregando formulário...";
    progressBar.style.width = "0%";
    nextStepButton.disabled = true;
    prevStepButton.disabled = true;
    submitButton.disabled = true;
    return;
  }

  steps.forEach((step, index) => {
    step.classList.toggle("is-active", index === currentStep);
  });

  const progress = ((currentStep + 1) / steps.length) * 100;
  progressBar.style.width = `${progress}%`;
  stepCounter.textContent = `Pergunta ${currentStep + 1} de ${steps.length}`;
  prevStepButton.disabled = currentStep === 0;
  nextStepButton.disabled = false;
  submitButton.disabled = false;
  leadForm.classList.toggle("is-last-step", currentStep === steps.length - 1);

  const activeField = steps[currentStep].querySelector("input, select, textarea");
  activeField?.focus();
}

function validateCurrentStep() {
  if (!steps[currentStep]) {
    return false;
  }
  const fields = Array.from(steps[currentStep].querySelectorAll("input, select, textarea"));
  return fields.every((field) => field.reportValidity());
}

function openModal(event) {
  event.preventDefault();
  modal.classList.add("is-open");
  modal.setAttribute("aria-hidden", "false");
  document.body.classList.add("modal-open");
  currentStep = 0;
  leadForm.classList.remove("is-submitted");
  leadForm.reset();
  formSuccess.classList.remove("is-visible");
  if (whatsappConfirm) {
    setWhatsAppConfirmState();
  }
  updateWizard();
}

function closeModal() {
  modal.classList.remove("is-open");
  modal.setAttribute("aria-hidden", "true");
  document.body.classList.remove("modal-open");
}

async function sendLeadToWebhook(payload) {
  const webhookUrl = getWebhookUrl();

  if (!webhookUrl) {
    throw new Error("Endpoint do CRM não configurado.");
  }

  // CRM: enviar o payload para o webhook/API que cria o lead no CRM.
  // WhatsApp/e-mail: o backend ou automacao deve disparar a notificacao ao receber este payload.
  // Pixel/tag de conversao: disparar evento de conversao apos resposta positiva da API.
  const response = await fetch(webhookUrl, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
    },
    body: JSON.stringify(payload),
  });

  const responseText = await response.text();
  let responseData = null;

  try {
    responseData = responseText ? JSON.parse(responseText) : null;
  } catch {
    responseData = null;
  }

  if (!response.ok || responseData?.ok === false) {
    const errorMessage = responseData?.error || responseText || "Resposta inválida do CRM.";
    throw new Error(`Falha ao enviar lead: ${response.status} ${errorMessage}`);
  }

  return responseData;
}

openButtons.forEach((button) => {
  button.addEventListener("click", openModal);
});

closeButtons.forEach((button) => {
  button.addEventListener("click", closeModal);
});

nextStepButton.addEventListener("click", () => {
  if (!validateCurrentStep()) {
    return;
  }

  currentStep = Math.min(currentStep + 1, steps.length - 1);
  updateWizard();
});

prevStepButton.addEventListener("click", () => {
  currentStep = Math.max(currentStep - 1, 0);
  updateWizard();
});

document.addEventListener("keydown", (event) => {
  if (event.key === "Escape" && modal.classList.contains("is-open")) {
    closeModal();
  }
});

leadForm.addEventListener("submit", async (event) => {
  event.preventDefault();

  if (!validateCurrentStep()) {
    return;
  }

  const payload = getFormPayload(leadForm);

  submitButton.disabled = true;
  submitButton.textContent = "Enviando...";

  try {
    const result = await sendLeadToWebhook(payload);
    setWhatsAppConfirmState(payload);

    leadForm.reset();
    currentStep = 0;
    updateWizard();
    leadForm.classList.add("is-submitted");
    if (result?.created === false) {
      formSuccess.textContent = "Este WhatsApp já está cadastrado no CRM. O contato existente não foi duplicado.";
    } else {
      formSuccess.textContent = formConfig?.success_message || "Recebemos seu cadastro! Em breve nossa equipe vai entrar em contato.";
    }
    formSuccess.classList.add("is-visible");

    // Conversao: chamar aqui eventos como gtag('event', 'generate_lead') ou fbq('track', 'Lead').
  } catch (error) {
    const errorMessage = error instanceof Error ? error.message : "Erro desconhecido.";
    alert(`Não foi possível enviar agora.\n\n${errorMessage}`);
    console.error(error);
  } finally {
    submitButton.disabled = false;
    submitButton.textContent = formConfig?.submit_label || "Enviar";
  }
});

loadPublicConfig();
loadPublicForm();
updateWizard();
